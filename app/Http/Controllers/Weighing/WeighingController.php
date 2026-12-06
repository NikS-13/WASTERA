<?php

namespace App\Http\Controllers\Weighing;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\WeighingEvidenceVersion;
use App\Models\WeighingRecord;
use App\Services\AuditTrail;
use App\Services\TransportWorkflow;
use App\Services\WeighingResultDocumentService;
use App\Support\WeightFormatter;
use App\Support\WeighingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WeighingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isWeighingStaff = $user->role === Role::Weighing;
        $canAccessQueue = $isWeighingStaff && $user->hasPermission('weighing.access');
        $canViewApprovedResults = $isWeighingStaff && $user->hasPermission('weighing.correction');

        $transactions = $canAccessQueue ? TransportTransaction::with(['vendor', 'vehicle', 'wasteType', 'origin', 'destination', 'currentWeighing'])
            ->where(function (Builder $query): void {
                $query->whereIn('status', [
                    TransactionStatus::AwaitingWeighing,
                    TransactionStatus::AwaitingTareVerification,
                    TransactionStatus::AwaitingLoading,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingGrossVerification,
                    TransactionStatus::AwaitingAdministration,
                    TransactionStatus::Completed,
                    TransactionStatus::AwaitingApproval,
                    TransactionStatus::ReverificationRequired,
                    TransactionStatus::RevisionRequired,
                    TransactionStatus::SupervisorRejected,
                    TransactionStatus::Approved,
                ])->orWhere(function (Builder $legacyQuery): void {
                    $legacyQuery->whereIn('status', [
                        TransactionStatus::AwaitingLoading,
                        TransactionStatus::AwaitingAdministration,
                        TransactionStatus::Completed,
                        TransactionStatus::AwaitingApproval,
                    ])->whereHas('currentWeighing', function (Builder $weighingQuery): void {
                        $weighingQuery->where(function (Builder $verificationQuery): void {
                            $verificationQuery->whereNull('tare_verified_at')
                                ->orWhere(function (Builder $grossVerificationQuery): void {
                                    $grossVerificationQuery->whereNotNull('gross_weight')
                                        ->whereNull('gross_verified_at');
                                });
                        });
                    });
                });
            })
            ->when(trim((string) $request->query('search')) !== '', function (Builder $query) use ($request): void {
                $search = trim((string) $request->query('search'));
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('iml_number', 'like', '%'.$search.'%')
                        ->orWhere('transaction_number', 'like', '%'.$search.'%')
                        ->orWhereHas('vendor', fn (Builder $vendorQuery) => $vendorQuery->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('vehicle', fn (Builder $vehicleQuery) => $vehicleQuery->where('plate_number', 'like', '%'.$search.'%'))
                        ->orWhereHas('wasteType', fn (Builder $wasteQuery) => $wasteQuery->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($request->filled('status'), function (Builder $query) use ($request): void {
                $status = (string) $request->query('status');
                match ($status) {
                    'waiting_tare' => $query->where('status', TransactionStatus::AwaitingWeighing),
                    'waiting_tare_verification' => $query->whereIn('status', [TransactionStatus::AwaitingTareVerification, TransactionStatus::AwaitingLoading])
                        ->whereHas('currentWeighing', fn (Builder $recordQuery) => $recordQuery->whereNull('tare_verified_at')),
                    'tare_verified' => $query->where('status', TransactionStatus::AwaitingLoading)
                        ->whereHas('currentWeighing', fn (Builder $recordQuery) => $recordQuery->whereNotNull('tare_verified_at')),
                    'waiting_gross' => $query->where('status', TransactionStatus::AwaitingGrossWeighing),
                    'waiting_gross_verification' => $query->where('status', TransactionStatus::AwaitingGrossVerification),
                    'waiting_supervisor' => $query->whereIn('status', [TransactionStatus::AwaitingApproval, TransactionStatus::ReverificationRequired]),
                    'approved' => $query->where('status', TransactionStatus::Approved),
                    'needs_correction' => $query->whereIn('status', [TransactionStatus::SupervisorRejected, TransactionStatus::RevisionRequired, TransactionStatus::Rejected]),
                    default => null,
                };
            })
            ->orderBy('scheduled_at')
            ->paginate(20)
            ->withQueryString() : collect();
        $correctionTransactions = $canViewApprovedResults ? TransportTransaction::with([
            'vendor',
            'currentWeighing.weigher',
        ])
            ->where('status', TransactionStatus::Approved)
            ->whereHas('currentWeighing')
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'corrections_page') : collect();

        return view('petugas_timbang.weighing.queue', [
            'canAccessQueue' => $canAccessQueue,
            'canViewApprovedResults' => $canViewApprovedResults,
            'transactions' => $transactions,
            'correctionTransactions' => $correctionTransactions,
            'statusFilters' => WeighingStatus::filters(),
            'selectedStatus' => (string) $request->query('status', ''),
            'search' => (string) $request->query('search', ''),
        ]);
    }

    public function create(TransportTransaction $transaction): View
    {
        abort_unless(auth()->user()?->role === Role::Weighing, 403);
        abort_unless(in_array($transaction->status, [
            TransactionStatus::AwaitingWeighing,
            TransactionStatus::AwaitingGrossWeighing,
        ], true), 403);

        $transaction->load('currentWeighing');
        abort_if(
            $transaction->status === TransactionStatus::AwaitingGrossWeighing
                && $transaction->currentWeighing?->tare_verified_at === null,
            403,
            'Tara harus diverifikasi sebelum form Bruto dibuka.',
        );

        return view('petugas_timbang.weighing.form', [
            'transaction' => $transaction->load(['vendor', 'vehicle', 'currentWeighing.tareWeigher']),
            'isTareStage' => $transaction->status === TransactionStatus::AwaitingWeighing,
        ]);
    }

    public function store(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $isTareStage = $transaction->status === TransactionStatus::AwaitingWeighing;
        $isGrossStage = $transaction->status === TransactionStatus::AwaitingGrossWeighing;
        abort_unless($isTareStage || $isGrossStage, 403);

        $currentWeighing = $isGrossStage ? $transaction->currentWeighing : null;
        abort_if($isGrossStage && $currentWeighing === null, 409, 'Catatan Tara untuk transaksi ini tidak ditemukan.');

        $weightField = $isTareStage ? 'tare_weight' : 'gross_weight';
        $request->merge([
            $weightField => $this->normalizeWeightInput($request->input($weightField)),
        ]);
        $rules = [
            $weightField => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
        ];
        $data = $request->validate($rules);
        $stage = $isTareStage ? 'tare' : 'gross';
        $data['evidence_path'] = $documents->placeholderPath(
            (int) $transaction->id,
            (string) Str::uuid(),
            $stage,
        );

        $record = DB::transaction(function () use ($workflow, $transaction, $data, $request, $isTareStage, $documents, $auditTrail, $stage): WeighingRecord {
            $record = $isTareStage
                ? $workflow->recordTare($transaction, $data, $request->user())
                : $workflow->recordGross($transaction, $data, $request->user());
            $artifact = $documents->persistSnapshot($transaction->fresh(), $record->fresh(), $stage);

            DB::table('weighing_records')->where('id', $record->id)->update([
                'evidence_path' => $artifact['path'],
                $stage.'_evidence_path' => $artifact['path'],
            ]);
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $stage,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());

            return $record->fresh();
        });

        return redirect()->route('transactions.show', $transaction)->with('status', $isTareStage
            ? 'Tara tersimpan dan berhasil dicatat. Status berubah menjadi Menunggu Verifikasi Tara; periksa hasil dan lakukan verifikasi Tara.'
            : 'Bruto tersimpan dan berhasil dicatat. Netto: '.WeightFormatter::format($record->net_weight).' Kg. Status berubah menjadi Menunggu Verifikasi Bruto; periksa Bruto dan Netto, lalu verifikasi.');
    }

    public function verifyTare(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyTare($transaction, $record, $request->user());
        $this->refreshStageDocuments($transaction, $record, ['tare'], $documents, $auditTrail, $request->user());

        return back()->with('status', 'Tara sudah terverifikasi. Tahap berikutnya: tandai pemuatan selesai, lalu catat Bruto setelah pemuatan.');
    }

    public function verifyGross(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyGross($transaction, $record, $request->user());
        $this->refreshStageDocuments($transaction, $record, ['gross'], $documents, $auditTrail, $request->user());

        return back()->with('status', 'Bruto dan Netto sudah terverifikasi Petugas Timbang. Hasil sekarang menunggu persetujuan akhir Supervisor.');
    }

    public function verifySupervisorStage(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        abort_unless(in_array($stage, ['tare', 'gross'], true), 404);

        $workflow->verifySupervisorStage($transaction, $record, $stage, $request->user());
        $this->refreshStageDocuments($transaction, $record, [$stage], $documents, $auditTrail, $request->user());

        return back()->with('status', $stage === 'tare'
            ? 'Tara terbaru berhasil diverifikasi Supervisor. Verifikasi Bruto sebelum memberikan persetujuan akhir.'
            : 'Bruto dan Netto terbaru berhasil diverifikasi Supervisor. Hasil siap untuk persetujuan akhir.');
    }

    public function correctValue(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $request->merge([
            'weight' => $this->normalizeWeightInput($request->input('weight')),
        ]);
        $data = $request->validate([
            'stage' => ['required', Rule::in(['tare', 'gross'])],
            'weight' => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
        ]);
        $stage = $data['stage'];

        DB::transaction(function () use ($request, $transaction, $record, $workflow, $documents, $auditTrail, $data, $stage): void {
            $correctedRecord = $workflow->reviseWeighing(
                $transaction,
                $record,
                $stage,
                (string) $data['weight'],
                $request->user(),
            );
            $this->refreshStageDocuments(
                $transaction,
                $correctedRecord,
                [$stage],
                $documents,
                $auditTrail,
                $request->user(),
            );
        });

        $statusMessage = $request->user()->role === Role::Supervisor
            ? ($stage === 'tare'
                ? 'Perubahan Tara berhasil disimpan. Periksa hasil terbaru sebelum persetujuan akhir.'
                : 'Perubahan Bruto berhasil disimpan. Periksa Bruto dan Netto terbaru sebelum persetujuan akhir.')
            : 'Perubahan hasil timbang tersimpan. Verifikasi sebelumnya dibatalkan dan harus dilakukan kembali.';

        return back()->with('status', $statusMessage);
    }

    public function requestCorrection(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $workflow->requestWeighingCorrection(
            $transaction,
            $record,
            trim((string) ($data['reason'] ?? '')),
            $request->user(),
        );

        return back()->with('status', 'Permintaan koreksi diajukan kepada Supervisor. Hasil timbang lama tetap tersimpan.');
    }

    public function evidence(Request $request, TransportTransaction $transaction, WeighingRecord $record): StreamedResponse
    {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $data = $request->validate([
            'stage' => ['nullable', Rule::in(['tare', 'gross'])],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $path = match ($data['stage'] ?? null) {
            'tare' => $record->tare_evidence_path,
            'gross' => $record->gross_evidence_path,
            default => $record->gross_evidence_path ?? $record->evidence_path,
        };
        abort_unless(is_string($path) && Storage::disk('transport_documents')->exists($path), 404, 'Bukti timbang tidak ditemukan.');
        $stageSuffix = isset($data['stage']) ? '-'.$data['stage'] : '';
        $filename = 'bukti-timbang-'.$transaction->transaction_number.'-v'.$record->version.$stageSuffix;
        $mimeType = Storage::disk('transport_documents')->mimeType($path) ?: 'application/octet-stream';

        return $this->privateFileResponse(
            $path,
            $filename,
            $mimeType,
            (bool) ($data['preview'] ?? false),
        );
    }

    public function evidenceVersion(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        WeighingEvidenceVersion $evidence,
    ): StreamedResponse {
        abort_unless(
            $record->transport_transaction_id === $transaction->id
                && $evidence->weighing_record_id === $record->id,
            404,
        );
        $data = $request->validate([
            'preview' => ['sometimes', 'boolean'],
        ]);
        abort_unless(Storage::disk('transport_documents')->exists($evidence->storage_path), 404, 'Bukti timbang tidak ditemukan.');

        return $this->privateFileResponse(
            $evidence->storage_path,
            $evidence->original_name,
            $evidence->mime_type,
            (bool) ($data['preview'] ?? false),
        );
    }

    public function resultDocument(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        WeighingResultDocumentService $documents,
    ): Response {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $data = $request->validate([
            'snapshot' => ['nullable', 'string', 'regex:/\A(?:tare|gross|approval-\d+|correction-\d+)\z/'],
            'version' => ['nullable', 'integer', 'min:1'],
            'download' => ['sometimes', 'boolean'],
        ]);
        $pdf = $documents->render(
            $transaction,
            $record,
            $data['snapshot'] ?? null,
            isset($data['version']) ? (int) $data['version'] : null,
        );
        $snapshotSuffix = isset($data['snapshot']) ? '-'.$data['snapshot'] : '';
        $filename = 'hasil-timbang-'.$transaction->transaction_number.'-v'.$record->version.$snapshotSuffix.'.pdf';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function privateFileResponse(string $path, string $filename, string $mimeType, bool $preview): StreamedResponse
    {
        $safeName = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'bukti-timbang';
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $downloadName = $safeName.($extension !== '' ? '.'.strtolower($extension) : '');

        if (! $preview) {
            return Storage::disk('transport_documents')->download(
                $path,
                $downloadName,
                ['Content-Type' => $mimeType, 'X-Content-Type-Options' => 'nosniff'],
            );
        }

        $stream = Storage::disk('transport_documents')->readStream($path);
        abort_if($stream === false, 404, 'Bukti timbang tidak dapat dibaca.');

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$downloadName.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function normalizeWeightInput(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        if (str_contains($value, ',')) {
            return str_replace(',', '.', str_replace('.', '', $value));
        }

        if (preg_match('/\A[+-]?\d{1,3}(?:\.\d{3})+\z/', $value) === 1) {
            return str_replace('.', '', $value);
        }

        return $value;
    }

    /**
     * @param  list<string>  $stages
     */
    private function refreshStageDocuments(
        TransportTransaction $transaction,
        WeighingRecord $record,
        array $stages,
        WeighingResultDocumentService $documents,
        AuditTrail $auditTrail,
        User $actor,
    ): void {
        $transaction->refresh();
        $record->refresh();
        $artifacts = $documents->persistStageSnapshots($transaction, $record, $stages);

        foreach ($artifacts as $snapshot => $artifact) {
            $auditTrail->record('weighing.result_document_generated', $record, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $snapshot,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'archive_version' => $artifact['archive_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $actor);
        }
    }
}
