<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\TransactionStatus;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\TransportTransaction;
use App\Models\WeighingCorrectionRequest;
use App\Models\WeighingRecord;
use App\Models\WeighingResultDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class WeighingResultDocumentService
{
    private const PRESENTATION_VERSION = 4;

    private const RELATIONS = [
        'vendor',
        'vehicle',
        'driver',
        'wasteType',
        'origin.company',
        'destination.company',
        'warehouse.company',
    ];

    public function __construct(private readonly TransportSnapshotService $transportSnapshots) {}

    public function placeholderPath(int $transactionId, string $nonce, string $stage): string
    {
        abort_unless(in_array($stage, ['tare', 'gross'], true), 404);

        return "generated-weighing/{$transactionId}/pending/{$stage}-{$nonce}.pdf";
    }

    /**
     * @return array{path: string, fingerprint: string, pdf_sha256: string, document_version: string, archive_version: int}
     */
    public function persistSnapshot(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $snapshot,
        ?Approval $approval = null,
        ?WeighingCorrectionRequest $correction = null,
    ): array {
        $context = $this->resolveSnapshot($transaction, $record, $snapshot, $approval, $correction);
        $fingerprint = $this->fingerprint($context);
        $path = $this->snapshotPath($context, $fingerprint);
        $metadataPath = $path.'.metadata.json';
        $disk = Storage::disk('transport_documents');

        if ($disk->exists($path) && $disk->exists($metadataPath)) {
            $metadata = json_decode($disk->get($metadataPath), true);
            $existingPdf = $disk->get($path);

            if (is_array($metadata)
                && ($metadata['fingerprint'] ?? null) === $fingerprint
                && ($metadata['presentation_version'] ?? null) === self::PRESENTATION_VERSION
                && is_string($metadata['pdf_sha256'] ?? null)
                && hash_equals($metadata['pdf_sha256'], hash('sha256', $existingPdf))) {
                $archiveVersion = $this->archive($context, $path, $fingerprint, $metadata['pdf_sha256']);

                return [
                    'path' => $path,
                    'fingerprint' => $fingerprint,
                    'pdf_sha256' => $metadata['pdf_sha256'],
                    'document_version' => $context['document_version'],
                    'archive_version' => $archiveVersion,
                ];
            }

        }

        $pdf = Pdf::loadView('workspace.documents.weighing-result', $this->viewData($context))
            ->setPaper('a4')
            ->output();

        $currentContext = $this->resolveSnapshot(
            $context['transaction'],
            $context['record'],
            $context['snapshot'],
            $context['approval'],
            $context['correction'],
        );

        if (! hash_equals($fingerprint, $this->fingerprint($currentContext))) {
            throw new RuntimeException('Hasil timbang berubah ketika PDF Bukti Penimbangan sedang dibuat.');
        }

        $pdfHash = hash('sha256', $pdf);
        $metadata = json_encode([
            'schema_version' => 1,
            'presentation_version' => self::PRESENTATION_VERSION,
            'transaction_id' => (string) $context['transaction']->getKey(),
            'weighing_record_id' => (string) $context['record']->getKey(),
            'snapshot' => $context['snapshot'],
            'document_version' => $context['document_version'],
            'document_stage' => $context['stage'],
            'verification_status' => $context['verification_status'],
            'fingerprint' => $fingerprint,
            'pdf_sha256' => $pdfHash,
            'generated_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        if (! $disk->put($path, $pdf) || ! $disk->put($metadataPath, $metadata)) {
            throw new RuntimeException('PDF Bukti Penimbangan tidak berhasil disimpan.');
        }

        $archiveVersion = $this->archive($context, $path, $fingerprint, $pdfHash);

        return [
            'path' => $path,
            'fingerprint' => $fingerprint,
            'pdf_sha256' => $pdfHash,
            'document_version' => $context['document_version'],
            'archive_version' => $archiveVersion,
        ];
    }

    /**
     * @param  list<string>  $snapshots
     * @return array<string, array{path: string, fingerprint: string, pdf_sha256: string, document_version: string, archive_version: int}>
     */
    public function persistStageSnapshots(
        TransportTransaction $transaction,
        WeighingRecord $record,
        array $snapshots,
    ): array {
        if (in_array('tare', $snapshots, true) && $record->gross_weight !== null) {
            $snapshots[] = 'gross';
        }

        $artifacts = [];
        foreach (array_unique($snapshots) as $snapshot) {
            abort_unless(in_array($snapshot, ['tare', 'gross'], true), 404);
            $artifacts[$snapshot] = $this->persistSnapshot($transaction, $record, $snapshot);
        }

        if ($artifacts === []) {
            return [];
        }

        $latestStage = $record->gross_weight !== null ? 'gross' : 'tare';
        $updates = ['evidence_path' => $artifacts[$latestStage]['path']];
        foreach ($artifacts as $stage => $artifact) {
            $updates[$stage.'_evidence_path'] = $artifact['path'];
        }

        DB::table('weighing_records')->where('id', $record->id)->update($updates);

        return $artifacts;
    }

    public function render(
        TransportTransaction $transaction,
        WeighingRecord $record,
        ?string $snapshot = null,
        ?int $version = null,
    ): string {
        $snapshot ??= $this->latestSnapshot($transaction, $record);

        if ($version !== null) {
            $path = $this->storedSnapshotPath($transaction, $record, $snapshot, $version);
            abort_if($path === null, 404, 'Versi dokumen timbang tidak ditemukan.');
        } else {
            $path = $this->storedSnapshotPath($transaction, $record, $snapshot);

            if ($path !== null) {
                $disk = Storage::disk('transport_documents');
                $metadata = json_decode($disk->get($path.'.metadata.json'), true);
                $context = $this->resolveSnapshot($transaction, $record, $snapshot);

                if (is_array($metadata)
                    && ($metadata['presentation_version'] ?? null) === self::PRESENTATION_VERSION
                    && is_string($metadata['fingerprint'] ?? null)
                    && hash_equals($this->fingerprint($context), $metadata['fingerprint'])) {
                    $pdf = $disk->get($path);

                    if (is_string($pdf)) {
                        return $pdf;
                    }
                }
            }

            $context = $this->resolveSnapshot($transaction, $record, $snapshot);
            $artifact = $this->persistSnapshot(
                $context['transaction'],
                $context['record'],
                $snapshot,
                $context['approval'],
                $context['correction'],
            );
            $path = $artifact['path'];
        }

        $pdf = Storage::disk('transport_documents')->get($path);

        if (! is_string($pdf)) {
            throw new RuntimeException('PDF Bukti Penimbangan tidak dapat dibaca.');
        }

        return $pdf;
    }

    private function storedSnapshotPath(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $snapshot,
        ?int $version = null,
    ): ?string {
        $archivedDocument = WeighingResultDocument::query()
            ->where('transport_transaction_id', $transaction->id)
            ->where('weighing_record_id', $record->id)
            ->where('snapshot', $snapshot)
            ->when($version !== null, fn ($query) => $query->where('version', $version))
            ->when($version === null, fn ($query) => $query->latest('version'))
            ->first();

        if ($archivedDocument !== null) {
            $disk = Storage::disk('transport_documents');
            if ($disk->exists($archivedDocument->storage_path)) {
                $pdf = $disk->get($archivedDocument->storage_path);
                if (hash_equals($archivedDocument->pdf_sha256, hash('sha256', $pdf))) {
                    return $archivedDocument->storage_path;
                }
            }
        }

        $path = match ($snapshot) {
            'tare' => $record->tare_evidence_path,
            'gross' => $record->gross_evidence_path,
            default => AuditLog::query()
                ->where('event', 'weighing.result_document_generated')
                ->where('subject_type', $record->getMorphClass())
                ->where('subject_id', $record->getKey())
                ->latest('id')
                ->get()
                ->first(fn (AuditLog $log): bool => data_get($log->properties, 'snapshot') === $snapshot)
                ?->properties['path'] ?? null,
        };

        if (! is_string($path) || ! str_starts_with($path, 'generated-weighing/')) {
            return null;
        }

        $disk = Storage::disk('transport_documents');
        $metadataPath = $path.'.metadata.json';

        if (! $disk->exists($path) || ! $disk->exists($metadataPath)) {
            return null;
        }

        $metadata = json_decode($disk->get($metadataPath), true);
        $pdf = $disk->get($path);

        if (! is_array($metadata)
            || ($metadata['transaction_id'] ?? null) !== (string) $transaction->getKey()
            || ($metadata['weighing_record_id'] ?? null) !== (string) $record->getKey()
            || ($metadata['snapshot'] ?? null) !== $snapshot
            || ($metadata['presentation_version'] ?? null) !== self::PRESENTATION_VERSION
            || ! is_string($metadata['pdf_sha256'] ?? null)
            || ! hash_equals($metadata['pdf_sha256'], hash('sha256', $pdf))) {
            return null;
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function archive(array $context, string $path, string $fingerprint, string $pdfHash): int
    {
        return DB::transaction(function () use ($context, $path, $fingerprint, $pdfHash): int {
            $record = WeighingRecord::query()->whereKey($context['record']->id)->lockForUpdate()->firstOrFail();
            $existing = WeighingResultDocument::query()
                ->where('weighing_record_id', $record->id)
                ->where('stage', $context['stage'])
                ->where('fingerprint', $fingerprint)
                ->first();

            if ($existing !== null) {
                return (int) $existing->version;
            }

            $version = ((int) WeighingResultDocument::query()
                ->where('weighing_record_id', $record->id)
                ->where('stage', $context['stage'])
                ->max('version')) + 1;
            WeighingResultDocument::query()->create([
                'transport_transaction_id' => $context['transaction']->id,
                'weighing_record_id' => $record->id,
                'stage' => $context['stage'],
                'version' => $version,
                'snapshot' => $context['snapshot'],
                'storage_path' => $path,
                'fingerprint' => $fingerprint,
                'pdf_sha256' => $pdfHash,
                'generated_at' => now('Asia/Jakarta')->utc(),
            ]);

            return $version;
        });
    }

    /**
     * @return array{
     *     transaction: TransportTransaction,
     *     record: WeighingRecord,
     *     snapshot: string,
     *     transport_snapshot: array<string, mixed>,
     *     stage: string,
     *     approval: ?Approval,
     *     correction: ?WeighingCorrectionRequest,
     *     verification_status: string,
     *     document_version: string
     * }
     */
    private function resolveSnapshot(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $snapshot,
        ?Approval $approval = null,
        ?WeighingCorrectionRequest $correction = null,
    ): array {
        $transaction = $transaction->fresh(self::RELATIONS);
        $record = $record->fresh(['tareWeigher', 'grossWeigher', 'weigher', 'tareCorrector', 'grossCorrector']);

        abort_unless(
            $transaction instanceof TransportTransaction
                && $record instanceof WeighingRecord
                && $record->transport_transaction_id === $transaction->id,
            404,
        );

        $stage = $snapshot;
        $verificationStatus = $this->stageVerificationStatus($transaction, $record, 'gross');

        if ($snapshot === 'tare') {
            abort_unless($record->tare_weight !== null, 404);
            $stage = 'tare';
            $verificationStatus = $this->stageVerificationStatus($transaction, $record, 'tare');
        } elseif ($snapshot === 'gross') {
            abort_unless($record->gross_weight !== null && $record->net_weight !== null, 404);
            $stage = 'gross';
        } elseif (preg_match('/\Aapproval-(\d+)\z/', $snapshot, $matches) === 1) {
            $approval = Approval::query()
                ->where('transport_transaction_id', $transaction->id)
                ->where('weighing_record_id', $record->id)
                ->findOrFail((int) $matches[1]);
            $approval->load('approver');
            $stage = 'approval';
            $verificationStatus = match ($approval->decision) {
                ApprovalDecision::Approved => 'Disetujui Supervisor',
                ApprovalDecision::Rejected => 'Ditolak Supervisor',
                ApprovalDecision::RevisionRequired => 'Memerlukan revisi Supervisor',
            };
        } elseif (preg_match('/\Acorrection-(\d+)\z/', $snapshot, $matches) === 1) {
            $correction = WeighingCorrectionRequest::query()
                ->where('transport_transaction_id', $transaction->id)
                ->where('weighing_record_id', $record->id)
                ->where('status', 'approved')
                ->findOrFail((int) $matches[1]);
            $correction->load('decider');
            $stage = 'correction';
            $verificationStatus = 'Koreksi disetujui Supervisor — penimbangan ulang menunggu';
        } else {
            abort(404);
        }

        return [
            'transaction' => $transaction,
            'record' => $record,
            'snapshot' => $snapshot,
            'transport_snapshot' => $this->transportSnapshots->resolve($transaction),
            'stage' => $stage,
            'approval' => $approval,
            'correction' => $correction,
            'verification_status' => $verificationStatus,
            'document_version' => 'WBT-'.$transaction->transaction_number.'-v'.$record->version.'-'.$snapshot,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function viewData(array $context): array
    {
        $record = $context['record'];
        $recordedAt = match ($context['stage']) {
            'tare' => $record->tare_weighed_at,
            'gross' => $record->gross_weighed_at,
            'approval' => $context['approval']?->created_at,
            'correction' => $context['correction']?->decided_at,
            default => $record->updated_at,
        };

        return [
            ...$context,
            'recorded_at' => $recordedAt,
            'generated_at' => now(),
            'is_tare_snapshot' => $context['stage'] === 'tare',
            'verificationStatus' => $context['verification_status'],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function fingerprint(array $context): string
    {
        $transaction = $context['transaction'];
        $record = $context['record'];
        $approval = $context['approval'];
        $correction = $context['correction'];

        return hash('sha256', json_encode([
            'presentation_version' => self::PRESENTATION_VERSION,
            'snapshot' => $context['snapshot'],
            'transaction' => [
                'id' => $transaction->id,
                'transaction_number' => $transaction->transaction_number,
                'iml_number' => $transaction->iml_number,
                'snapshot' => $context['transport_snapshot'],
                'status' => $transaction->status->value,
            ],
            'record' => [
                'id' => $record->id,
                'version' => $record->version,
                'status' => $record->status->value,
                'tare_weight' => $record->tare_weight,
                'tare_weighed_at' => $record->tare_weighed_at?->toIso8601String(),
                'tare_weighed_by' => $record->tareWeigher?->name ?? $record->weigher?->name,
                'tare_verified_at' => $record->tare_verified_at?->toIso8601String(),
                'tare_verified_by' => $record->tareVerifier?->name,
                'tare_corrected_at' => $record->tare_corrected_at?->toIso8601String(),
                'tare_corrected_by' => $record->tareCorrector?->name,
                'gross_weight' => $context['stage'] === 'tare' ? null : $record->gross_weight,
                'gross_weighed_at' => $context['stage'] === 'tare' ? null : $record->gross_weighed_at?->toIso8601String(),
                'gross_weighed_by' => $context['stage'] === 'tare' ? null : ($record->grossWeigher?->name ?? $record->weigher?->name),
                'gross_verified_at' => $context['stage'] === 'tare' ? null : $record->gross_verified_at?->toIso8601String(),
                'gross_verified_by' => $context['stage'] === 'tare' ? null : $record->grossVerifier?->name,
                'gross_corrected_at' => $context['stage'] === 'tare' ? null : $record->gross_corrected_at?->toIso8601String(),
                'gross_corrected_by' => $context['stage'] === 'tare' ? null : $record->grossCorrector?->name,
                'net_weight' => $context['stage'] === 'tare' ? null : $record->net_weight,
                'created_at' => $record->created_at?->toIso8601String(),
                'updated_at' => $record->updated_at?->toIso8601String(),
            ],
            'approval' => $approval === null ? null : [
                'id' => $approval->id,
                'decision' => $approval->decision->value,
                'note' => $approval->note,
                'decided_by' => $approval->approver?->name,
                'created_at' => $approval->created_at?->toIso8601String(),
            ],
            'correction' => $correction === null ? null : [
                'id' => $correction->id,
                'status' => $correction->status,
                'reason' => $correction->request_reason,
                'decision_note' => $correction->decision_note,
                'decided_at' => $correction->decided_at?->toIso8601String(),
            ],
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function snapshotPath(array $context, string $fingerprint): string
    {
        return 'generated-weighing/'.$context['transaction']->id
            .'/record-'.$context['record']->id
            .'/v'.$context['record']->version
            .'/'.$context['snapshot'].'-'.$fingerprint.'.pdf';
    }

    private function latestSnapshot(TransportTransaction $transaction, WeighingRecord $record): string
    {
        $transaction = $transaction->fresh();
        $record = $record->fresh();

        abort_unless(
            $transaction instanceof TransportTransaction
                && $record instanceof WeighingRecord
                && $record->transport_transaction_id === $transaction->id,
            404,
        );

        $approval = $transaction->approvals()
            ->where('weighing_record_id', $record->id)
            ->latest('id')
            ->first();
        $correction = $record->correctionRequests()
            ->where('status', 'approved')
            ->latest('id')
            ->first();

        if ($correction !== null
            && ($approval === null
                || ($correction->decided_at !== null
                    && $approval->created_at !== null
                    && $correction->decided_at->greaterThan($approval->created_at)))) {
            return 'correction-'.$correction->id;
        }

        if ($approval !== null) {
            return 'approval-'.$approval->id;
        }

        return $record->net_weight !== null ? 'gross' : 'tare';
    }

    private function stageVerificationStatus(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
    ): string {
        if ($transaction->status === TransactionStatus::Approved) {
            return 'Disetujui Supervisor';
        }

        if ($transaction->status === TransactionStatus::SupervisorRejected) {
            return 'Ditolak Supervisor';
        }

        if ($transaction->status === TransactionStatus::ReverificationRequired) {
            return 'Perlu verifikasi ulang Supervisor';
        }

        if ($transaction->status === TransactionStatus::AwaitingApproval) {
            return $stage === 'tare'
                ? 'Tara terverifikasi Petugas Timbang · menunggu Supervisor'
                : 'Bruto terverifikasi Petugas Timbang · menunggu Supervisor';
        }

        $verifiedAt = $stage === 'tare'
            ? $record->tare_verified_at
            : $record->gross_verified_at;

        if ($verifiedAt !== null) {
            return ucfirst($stage).' terverifikasi Petugas Timbang';
        }

        return $stage === 'tare'
            ? 'Menunggu verifikasi Tara oleh Petugas Timbang'
            : 'Menunggu verifikasi Bruto oleh Petugas Timbang';
    }
}
