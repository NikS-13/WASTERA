<?php

namespace App\Http\Controllers\Weighing;

use App\Enums\TransactionStatus;
use App\Enums\WeighingRecordStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\WeighingEvidenceVersion;
use App\Models\WeighingRecord;
use App\Services\AuditTrail;
use App\Services\WeighingResultDocumentService;
use App\Services\TransportWorkflow;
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
        $canAccessQueue = $user->hasPermission('weighing.access');
        $canRequestCorrection = $user->hasPermission('weighing.correction');

        $transactions = $canAccessQueue ? TransportTransaction::with(['vendor', 'vehicle', 'wasteType', 'origin', 'destination'])
            ->whereIn('status', [
                TransactionStatus::AwaitingWeighing,
                TransactionStatus::AwaitingGrossWeighing,
            ])
            ->orderBy('scheduled_at')
            ->paginate(20) : collect();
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
        ]);
    }

    public function create(TransportTransaction $transaction): View
    {
        abort_unless(in_array($transaction->status, [
            TransactionStatus::AwaitingWeighing,
            TransactionStatus::AwaitingGrossWeighing,
        ], true), 403);

        return view('petugas_timbang.weighing.form', [
            'transaction' => $transaction->load(['vendor', 'vehicle', 'currentWeighing.tareWeigher']),
            'isTareStage' => $transaction->status === TransactionStatus::AwaitingWeighing,
        ]);
    }

    public function store(
        Request $request,
        TransportTransaction $transaction,
        TransportWorkflow $workflow,
    ): RedirectResponse {
        $isTareStage = $transaction->status === TransactionStatus::AwaitingWeighing;
        $isGrossStage = $transaction->status === TransactionStatus::AwaitingGrossWeighing;
        abort_unless($isTareStage || $isGrossStage, 403);

        $currentWeighing = $isGrossStage ? $transaction->currentWeighing : null;
        abort_if($isGrossStage && $currentWeighing === null, 409, 'Catatan Tara untuk transaksi ini tidak ditemukan.');

        $weightField = $isTareStage ? 'tare_weight' : 'gross_weight';
        $timeField = $isTareStage ? 'tare_weighed_at' : 'gross_weighed_at';
        $ticketField = $isTareStage ? 'tare_ticket_reference' : 'gross_ticket_reference';
        $ticketRule = Rule::unique('weighing_records', 'ticket_reference');

        if ($currentWeighing !== null) {
            $ticketRule->ignore($currentWeighing->id);
        }

        $rules = [
            $weightField => ['required', 'numeric', 'min:0', 'decimal:0,3', 'max:99999999999.999'],
            $timeField => ['required', 'date'],
            $ticketField => [
                'nullable',
                'string',
                'max:100',
                $ticketRule,
            ],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
        $data = $request->validate($rules);

        $file = $data['evidence'];
        $path = $file->store((string) $transaction->id, 'transport_documents');

        if ($path === false) {
            return back()->withErrors(['evidence' => 'Bukti timbang tidak berhasil disimpan. Silakan coba kembali.'])->withInput();
        }

        try {
            DB::transaction(function () use ($workflow, $transaction, $data, $path, $request, $isTareStage): void {
                $weighingData = [
                    ...$data,
                    'evidence_path' => $path,
                    'evidence_original_name' => Str::limit(basename($data['evidence']->getClientOriginalName()), 255, ''),
                    'evidence_mime_type' => (string) $data['evidence']->getMimeType(),
                    'evidence_file_size' => $data['evidence']->getSize(),
                ];

                if ($isTareStage) {
                    $workflow->recordTare($transaction, $weighingData, $request->user());
                } else {
                    $workflow->recordGross($transaction, $weighingData, $request->user());
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($path);

            throw $exception;
        }

        return redirect()->route('weighing.index')->with('status', $isTareStage
            ? 'Hasil penimbangan Tara disimpan. Petugas Operasional perlu menandai pemuatan selesai sebelum Bruto dicatat.'
            : 'Penimbangan Tara dan Bruto lengkap. Netto dihitung otomatis; kelengkapan administrasi menentukan status selesai.');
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
        abort_unless($record->net_weight !== null, 404, 'Dokumen hasil timbang tersedia setelah Tara dan Bruto tercatat.');

        $pdf = $documents->render($transaction, $record);
        $filename = 'hasil-timbang-'.$transaction->transaction_number.'-v'.$record->version.'.pdf';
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
