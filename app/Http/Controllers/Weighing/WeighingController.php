<?php

namespace App\Http\Controllers\Weighing;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Enums\WeighingRecordStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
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
        $canRequestCorrection = $isWeighingStaff && $user->hasPermission('weighing.correction');

        $transactions = $canAccessQueue ? TransportTransaction::with(['vendor', 'vehicle', 'wasteType', 'origin', 'destination', 'currentWeighing'])
            ->where(function (Builder $query): void {
                $query->whereIn('status', [
                    TransactionStatus::AwaitingWeighing,
                    TransactionStatus::AwaitingTareVerification,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingGrossVerification,
                    TransactionStatus::SupervisorRejected,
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
        $correctionTransactions = $canRequestCorrection ? TransportTransaction::with([
            'vendor',
            'currentWeighing.weigher',
        ])
            ->where('status', TransactionStatus::Approved)
            ->whereHas('currentWeighing')
            ->whereDoesntHave('correctionRequests', fn (Builder $query) => $query->where('status', 'pending'))
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'corrections_page') : collect();

        return view('petugas_timbang.weighing.queue', [
            'canAccessQueue' => $canAccessQueue,
            'canRequestCorrection' => $canRequestCorrection,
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
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyTare($transaction, $record, $request->user());

        return back()->with('status', 'Tara sudah terverifikasi. Tahap berikutnya: tandai pemuatan selesai, lalu catat Bruto setelah pemuatan.');
    }

    public function verifyGross(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);
        $workflow->verifyGross($transaction, $record, $request->user());

        return back()->with('status', 'Bruto dan Netto sudah terverifikasi Petugas Timbang. Hasil sekarang menunggu persetujuan akhir Supervisor.');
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
        $data = $request->validate([
            'stage' => ['required', Rule::in(['tare', 'gross'])],
            'weight' => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $stage = $data['stage'];

        DB::transaction(function () use ($request, $transaction, $record, $workflow, $documents, $auditTrail, $data, $stage): void {
            $correctedRecord = $workflow->correctWeighing(
                $transaction,
                $record,
                $stage,
                (string) $data['weight'],
                trim($data['reason']),
                $request->user(),
            );
            $artifact = $documents->persistSnapshot($transaction->fresh(), $correctedRecord, $stage);
            DB::table('weighing_records')->where('id', $correctedRecord->id)->update([
                $stage.'_evidence_path' => $artifact['path'],
            ]);
            $auditTrail->record('weighing.result_document_generated', $correctedRecord, [
                'transaction_number' => $transaction->transaction_number,
                'snapshot' => $stage,
                'path' => $artifact['path'],
                'document_version' => $artifact['document_version'],
                'archive_version' => $artifact['archive_version'],
                'fingerprint' => $artifact['fingerprint'],
                'pdf_sha256' => $artifact['pdf_sha256'],
            ], actor: $request->user());
        });

        return back()->with('status', 'Koreksi disimpan dalam riwayat audit. Waktu penimbangan asli tidak berubah.');
    }

    public function requestCorrection(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        TransportWorkflow $workflow,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $workflow->requestWeighingCorrection(
            $transaction,
            $record,
            trim($data['reason']),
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

    public function replaceEvidence(
        Request $request,
        TransportTransaction $transaction,
        WeighingRecord $record,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($record->transport_transaction_id === $transaction->id, 404);

        $data = $request->validate([
            'stage' => ['required', Rule::in(['tare', 'gross'])],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $stage = $data['stage'];
        $hasRecordedStage = $stage === 'tare'
            ? $record->tare_weight !== null && $record->tare_weighed_at !== null
            : $record->gross_weight !== null && $record->gross_weighed_at !== null;

        abort_unless($hasRecordedStage && $record->status === WeighingRecordStatus::Current, 403);

        $file = $data['evidence'];
        $path = $file->store(
            $transaction->id.'/weighing/'.$record->id.'/'.$stage,
            'transport_documents',
        );

        if ($path === false) {
            return back()->withErrors(['evidence' => 'Bukti timbang tidak berhasil disimpan. Silakan coba kembali.'])->withInput();
        }

        try {
            DB::transaction(function () use ($request, $transaction, $record, $stage, $file, $path, $auditTrail): void {
                $lockedTransaction = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
                $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

                abort_unless(
                    $lockedRecord->transport_transaction_id === $lockedTransaction->id
                        && $lockedRecord->status === WeighingRecordStatus::Current
                        && ($stage === 'tare'
                            ? $lockedRecord->tare_weight !== null && $lockedRecord->tare_weighed_at !== null
                            : $lockedRecord->gross_weight !== null && $lockedRecord->gross_weighed_at !== null),
                    403,
                );

                $version = ((int) $lockedRecord->evidenceVersions()->where('stage', $stage)->max('version')) + 1;
                $evidenceVersion = $lockedRecord->evidenceVersions()->create([
                    'stage' => $stage,
                    'version' => $version,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'storage_path' => $path,
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);

                $auditTrail->record('weighing.evidence_replaced', $evidenceVersion, [
                    'transaction_number' => $lockedTransaction->transaction_number,
                    'weighing_record_id' => $lockedRecord->id,
                    'stage' => $stage,
                    'version' => $version,
                    'original_name' => $evidenceVersion->original_name,
                    'file_size' => $evidenceVersion->file_size,
                ], actor: $request->user());
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($path);

            throw $exception;
        }

        return redirect()->route('transactions.show', $transaction)->with('status', 'Bukti timbang disimpan sebagai versi baru. Bukti sebelumnya tetap tersedia dalam riwayat.');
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
}
