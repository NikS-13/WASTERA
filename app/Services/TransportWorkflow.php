<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Enums\WeighingRecordStatus;
use App\Models\Approval;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\WeighingCorrectionRequest;
use App\Models\WeighingEvidenceVersion;
use App\Models\WeighingRecord;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransportWorkflow
{
    public function __construct(
        private readonly AuditTrail $auditTrail,
        private readonly VendorInvoiceAutomationService $vendorInvoiceAutomation,
        private readonly ImlNumberRegistry $imlNumberRegistry,
        private readonly GeneratedTransportDocumentService $generatedDocuments,
        private readonly TransportSnapshotService $transportSnapshots,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTransaction(array $data, User $actor): TransportTransaction
    {
        $imlNumber = (string) ($data['iml_number'] ?? '');

        if (preg_match('/\A[0-9]{8}\z/', $imlNumber) !== 1) {
            throw ValidationException::withMessages([
                'iml_number' => $imlNumber === ''
                    ? 'Nomor IML wajib diisi.'
                    : (strlen($imlNumber) !== 8
                        ? 'Nomor IML harus tepat 8 digit.'
                        : 'Nomor IML hanya boleh berisi angka 0-9.'),
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $imlNumber): TransportTransaction {
            if ($this->imlNumberRegistry->isReserved($imlNumber)) {
                throw ValidationException::withMessages([
                    'iml_number' => 'Nomor IML sudah digunakan.',
                ]);
            }

            $origin = $this->requireOriginLocation((int) $data['origin_location_id']);
            $this->requireDestinationLocation((int) $data['destination_location_id']);
            unset($data['destination_company_id'], $data['warehouse_id']);
            $data['scheduled_at'] = $this->localDateTimeToUtc($data['scheduled_at']);
            $transaction = TransportTransaction::create([
                ...$data,
                'warehouse_id' => $origin->warehouse_id,
                'iml_number' => $imlNumber,
                'iml_recorded_at' => now(),
                'iml_recorded_by' => $actor->id,
                'transaction_number' => 'TRX-'.Str::upper((string) Str::ulid()),
                'status' => TransactionStatus::Scheduled,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $transaction->update([
                'document_snapshot' => $this->transportSnapshots->capture($transaction),
            ]);

            $this->imlNumberRegistry->reserve($imlNumber, (int) $transaction->getKey());
            $this->auditTrail->record('transport.created', $transaction, $this->safeTransactionSnapshot($transaction), actor: $actor);

            return $transaction;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTransaction(TransportTransaction $transaction, array $data, User $actor): TransportTransaction
    {
        return DB::transaction(function () use ($transaction, $data, $actor): TransportTransaction {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isEditableByOperational()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi tidak dapat diubah pada status saat ini.',
                ]);
            }

            $originLocationId = (int) ($data['origin_location_id'] ?? $locked->origin_location_id);
            $destinationLocationId = (int) ($data['destination_location_id'] ?? $locked->destination_location_id);
            if ($originLocationId === $destinationLocationId) {
                throw ValidationException::withMessages([
                    'destination_location_id' => 'Lokasi asal dan tujuan harus berbeda.',
                ]);
            }

            $warehouseId = $originLocationId === (int) $locked->origin_location_id
                ? $locked->warehouse_id
                : $this->requireOriginLocation($originLocationId)->warehouse_id;

            if ($destinationLocationId !== (int) $locked->destination_location_id) {
                $this->requireDestinationLocation($destinationLocationId);
            }

            unset($data['destination_company_id'], $data['warehouse_id']);
            $imlNumber = (string) ($data['iml_number'] ?? $locked->iml_number ?? '');

            if (preg_match('/\A[0-9]{8}\z/', $imlNumber) !== 1) {
                throw ValidationException::withMessages([
                    'iml_number' => $imlNumber === ''
                        ? 'Nomor IML wajib diisi.'
                        : (strlen($imlNumber) !== 8
                            ? 'Nomor IML harus tepat 8 digit.'
                            : 'Nomor IML hanya boleh berisi angka 0-9.'),
                ]);
            }

            $scheduledAt = $this->localDateTimeToUtc($data['scheduled_at'] ?? $locked->scheduled_at);
            $scheduleChanged = ! $scheduledAt->equalTo($locked->scheduled_at);
            $scheduleChangeReason = trim((string) ($data['schedule_change_reason'] ?? ''));
            unset($data['schedule_change_reason']);

            if ($scheduleChanged && mb_strlen($scheduleChangeReason) < 5) {
                throw ValidationException::withMessages([
                    'schedule_change_reason' => 'Jelaskan alasan perubahan jadwal, minimal 5 karakter.',
                ]);
            }

            if ($locked->weighingRecords()->exists()
                && ((int) ($data['vendor_id'] ?? $locked->vendor_id) !== (int) $locked->vendor_id
                    || (int) ($data['vehicle_id'] ?? $locked->vehicle_id) !== (int) $locked->vehicle_id)) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'Vendor dan kendaraan tidak dapat diubah setelah penimbangan tercatat. Buat transaksi baru atau ajukan koreksi timbang melalui Supervisor.',
                ]);
            }

            $before = $this->safeTransactionSnapshot($locked);
            $previousDocumentSnapshot = $locked->document_snapshot;
            $previousReferences = $locked->only([
                'vendor_id',
                'vehicle_id',
                'driver_id',
                'waste_type_id',
                'origin_location_id',
                'destination_location_id',
                'warehouse_id',
            ]);
            $imlChanged = $imlNumber !== $locked->iml_number;
            if ($imlChanged) {
                if ($this->imlNumberRegistry->isReserved($imlNumber)) {
                    throw ValidationException::withMessages([
                        'iml_number' => 'Nomor IML sudah digunakan.',
                    ]);
                }

                $this->imlNumberRegistry->reserve($imlNumber, (int) $locked->getKey());
            }

            $locked->update([
                ...$data,
                'origin_location_id' => $originLocationId,
                'destination_location_id' => $destinationLocationId,
                'warehouse_id' => $warehouseId,
                'scheduled_at' => $scheduledAt,
                'iml_number' => $imlNumber,
                ...($imlChanged || $locked->iml_recorded_at === null ? [
                    'iml_recorded_at' => now(),
                    'iml_recorded_by' => $actor->id,
                ] : []),
                'updated_by' => $actor->id,
            ]);
            $locked->unsetRelations();
            $capturedSnapshot = $this->transportSnapshots->capture($locked);
            foreach ([
                'vendor_id' => 'vendor',
                'vehicle_id' => 'vehicle',
                'driver_id' => 'driver',
                'waste_type_id' => 'waste_type',
                'origin_location_id' => 'origin',
                'destination_location_id' => 'destination',
                'warehouse_id' => 'warehouse',
            ] as $reference => $snapshotKey) {
                if (($previousReferences[$reference] ?? null) === $locked->{$reference}
                    && is_array($previousDocumentSnapshot)
                    && array_key_exists($snapshotKey, $previousDocumentSnapshot)) {
                    $capturedSnapshot[$snapshotKey] = $previousDocumentSnapshot[$snapshotKey];
                }
            }
            $locked->update([
                'document_snapshot' => $capturedSnapshot,
            ]);

            $this->auditTrail->record('transport.updated', $locked, [
                'before' => $before,
                'after' => $this->safeTransactionSnapshot($locked->fresh()),
            ], reason: $scheduleChanged ? $scheduleChangeReason : null, actor: $actor);

            return $locked->fresh();
        });
    }

    private function requireOriginLocation(int $locationId): Location
    {
        $location = Location::query()
            ->whereKey($locationId)
            ->where('is_active', true)
            ->whereIn('location_type', ['asal', 'keduanya'])
            ->whereHas('company', fn ($query) => $query->where('is_active', true))
            ->with(['company', 'warehouse'])
            ->first();

        if ($location === null) {
            throw ValidationException::withMessages([
                'origin_location_id' => 'Pilih lokasi asal aktif yang memiliki perusahaan aktif dan peran Asal.',
            ]);
        }

        if ($location->warehouse !== null
            && (! $location->warehouse->is_active
                || (int) $location->warehouse->company_id !== (int) $location->company_id)) {
            throw ValidationException::withMessages([
                'origin_location_id' => 'Gudang yang terhubung ke lokasi asal tidak aktif atau bukan milik perusahaan tersebut.',
            ]);
        }

        return $location;
    }

    private function requireDestinationLocation(int $locationId): Location
    {
        $location = Location::query()
            ->whereKey($locationId)
            ->where('is_active', true)
            ->whereIn('location_type', ['tujuan', 'keduanya'])
            ->whereHas('company', fn ($query) => $query->where('is_active', true))
            ->first();

        if ($location === null) {
            throw ValidationException::withMessages([
                'destination_location_id' => 'Pilih lokasi tujuan aktif yang memiliki perusahaan aktif dan peran Tujuan.',
            ]);
        }

        return $location;
    }

    public function markInTransit(TransportTransaction $transaction, User $actor): void
    {
        $this->transition(
            $transaction,
            $actor,
            [TransactionStatus::Scheduled],
            TransactionStatus::InTransit,
            'transport.marked_in_transit',
            requiresWaybill: true,
        );
    }

    public function sendToWeighing(
        TransportTransaction $transaction,
        User $actor,
        DateTimeInterface|string|null $actualArrivalAt = null,
    ): void {
        DB::transaction(function () use ($transaction, $actor, $actualArrivalAt): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::InTransit) {
                throw ValidationException::withMessages([
                    'transaction' => 'Kedatangan hanya dapat dicatat dari status Dalam Perjalanan.',
                ]);
            }

            $arrivedAt = $this->localDateTimeToUtc($actualArrivalAt ?? now('Asia/Jakarta'));

            if ($arrivedAt->isAfter(now())) {
                throw ValidationException::withMessages([
                    'arrived_at' => 'Waktu kedatangan aktual tidak boleh di masa depan.',
                ]);
            }

            $arrivalDelayMinutes = max(
                0,
                intdiv($arrivedAt->getTimestamp() - $locked->scheduled_at->getTimestamp(), 60),
            );

            $locked->update([
                'arrived_at' => $arrivedAt,
                'arrived_by' => $actor->id,
                'arrival_delay_minutes' => $arrivalDelayMinutes,
                'status' => TransactionStatus::AwaitingWeighing,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('transport.sent_to_weighing', $locked, [
                'status' => TransactionStatus::AwaitingWeighing->value,
                'arrived_at' => $arrivedAt->toIso8601String(),
                'arrival_delay_minutes' => $arrivalDelayMinutes,
            ], actor: $actor);
        });
    }

    public function markLoadingComplete(TransportTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::AwaitingLoading
                || ! $locked->currentWeighing()->whereNotNull('tare_weighed_at')->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Pemuatan hanya dapat ditandai selesai setelah penimbangan Tara tercatat.',
                ]);
            }

            $locked->update([
                'loading_completed_at' => now(),
                'loading_completed_by' => $actor->id,
                'status' => TransactionStatus::AwaitingGrossWeighing,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('transport.loading_completed', $locked, [
                'transaction_number' => $locked->transaction_number,
            ], actor: $actor);
        });
    }

    public function submitForApproval(TransportTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [TransactionStatus::Rejected, TransactionStatus::Cancelled], true)
                || ! $locked->currentWeighing()->whereNotNull('net_weight')->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Pemantauan Supervisor tersedia setelah hasil Netto tercatat pada transaksi aktif.',
                ]);
            }

            $this->auditTrail->record('transport.submitted_for_monitoring', $locked, [
                'weighing_record_id' => $locked->currentWeighing()->value('id'),
                'document_count' => $locked->documents()->count(),
                'status' => $locked->status->value,
            ], actor: $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordTare(TransportTransaction $transaction, array $data, User $actor): WeighingRecord
    {
        return DB::transaction(function () use ($transaction, $data, $actor): WeighingRecord {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::AwaitingWeighing) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi belum menunggu penimbangan atau menunggu persetujuan koreksi.',
                ]);
            }

            $tareWeighedAt = $this->localDateTimeToUtc($data['tare_weighed_at'])->startOfSecond();

            if ($tareWeighedAt->isAfter(now()->startOfSecond())) {
                throw ValidationException::withMessages([
                    'tare_weighed_at' => 'Waktu timbang Tara tidak boleh di masa depan.',
                ]);
            }

            $tare = $this->toMilliUnits((string) $data['tare_weight']);
            $approvedCorrection = $locked->correctionRequests()
                ->where('status', 'approved')
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($locked->weighingRecords()->exists() && $approvedCorrection === null) {
                throw ValidationException::withMessages([
                    'transaction' => 'Penimbangan ulang memerlukan persetujuan permintaan koreksi Supervisor.',
                ]);
            }

            $current = $locked->currentWeighing()->lockForUpdate()->first();
            $version = ((int) $locked->weighingRecords()->max('version')) + 1;

            if ($current !== null) {
                $current->update(['status' => WeighingRecordStatus::Superseded]);
            }

            if ($approvedCorrection !== null) {
                $approvedCorrection->update(['used_at' => now()]);
            }

            $record = $locked->weighingRecords()->create([
                'version' => $version,
                'tare_weight' => $this->fromMilliUnits($tare),
                'weighed_vehicle_id' => $locked->vehicle_id,
                'weighed_at' => $tareWeighedAt,
                'tare_weighed_at' => $tareWeighedAt,
                'ticket_reference' => $data['tare_ticket_reference'] ?: null,
                'tare_ticket_reference' => $data['tare_ticket_reference'] ?: null,
                'evidence_path' => $data['evidence_path'],
                'tare_evidence_path' => $data['evidence_path'],
                'weighed_by' => $actor->id,
                'tare_weighed_by' => $actor->id,
                'status' => WeighingRecordStatus::Current,
            ]);
            $evidenceVersion = $this->recordInitialEvidenceVersion($record, 'tare', $data, $actor);

            $locked->update([
                'status' => TransactionStatus::AwaitingLoading,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.tare_recorded', $record, [
                'transaction_number' => $locked->transaction_number,
                'version' => $version,
                'tare_weight' => $record->tare_weight,
                'tare_weighed_at' => $record->tare_weighed_at?->toIso8601String(),
                'vehicle_id' => $record->weighed_vehicle_id,
                'evidence_version_id' => $evidenceVersion?->id,
                'correction_request_id' => $approvedCorrection?->id,
            ], actor: $actor);

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordGross(TransportTransaction $transaction, array $data, User $actor): WeighingRecord
    {
        return DB::transaction(function () use ($transaction, $data, $actor): WeighingRecord {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::AwaitingGrossWeighing) {
                throw ValidationException::withMessages([
                    'transaction' => 'Penimbangan Tara harus dicatat sebelum penimbangan Bruto.',
                ]);
            }

            $record = WeighingRecord::query()
                ->where('transport_transaction_id', $locked->id)
                ->where('status', WeighingRecordStatus::Current)
                ->lockForUpdate()
                ->first();

            if ($record === null || $record->tare_weighed_at === null || (int) $record->weighed_vehicle_id !== (int) $locked->vehicle_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Catatan Tara aktif untuk kendaraan transaksi ini tidak ditemukan.',
                ]);
            }

            if ($locked->loading_completed_at === null) {
                throw ValidationException::withMessages([
                    'transaction' => 'Pemuatan limbah harus ditandai selesai sebelum penimbangan Bruto.',
                ]);
            }

            $grossWeighedAt = $this->localDateTimeToUtc($data['gross_weighed_at'])->startOfSecond();
            $tareWeighedAt = Carbon::parse($record->tare_weighed_at)->startOfSecond();

            if ($grossWeighedAt->isAfter(now()->startOfSecond())) {
                throw ValidationException::withMessages([
                    'gross_weighed_at' => 'Waktu timbang Bruto tidak boleh di masa depan.',
                ]);
            }

            if (! $grossWeighedAt->isAfter($tareWeighedAt)) {
                throw ValidationException::withMessages([
                    'gross_weighed_at' => 'Waktu timbang Bruto harus setelah penimbangan Tara.',
                ]);
            }

            $gross = $this->toMilliUnits((string) $data['gross_weight']);
            $tare = $this->toMilliUnits((string) $record->tare_weight);

            if ($gross < $tare) {
                throw ValidationException::withMessages([
                    'gross_weight' => 'Bruto tidak boleh lebih kecil daripada Tara.',
                ]);
            }

            $record->update([
                'gross_weight' => $this->fromMilliUnits($gross),
                'net_weight' => $this->fromMilliUnits($gross - $tare),
                'gross_weighed_at' => $grossWeighedAt,
                'weighed_at' => $grossWeighedAt,
                'gross_ticket_reference' => $data['gross_ticket_reference'] ?: null,
                'ticket_reference' => $data['gross_ticket_reference'] ?: $record->ticket_reference,
                'gross_evidence_path' => $data['evidence_path'],
                'evidence_path' => $data['evidence_path'],
                'gross_weighed_by' => $actor->id,
                'weighed_by' => $actor->id,
            ]);
            $evidenceVersion = $this->recordInitialEvidenceVersion($record, 'gross', $data, $actor);

            $locked->update([
                'status' => TransactionStatus::AwaitingAdministration,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.gross_recorded', $record, [
                'transaction_number' => $locked->transaction_number,
                'version' => $record->version,
                'gross_weight' => $record->gross_weight,
                'tare_weight' => $record->tare_weight,
                'net_weight' => $record->net_weight,
                'gross_weighed_at' => $record->gross_weighed_at?->toIso8601String(),
                'vehicle_id' => $record->weighed_vehicle_id,
                'evidence_version_id' => $evidenceVersion?->id,
            ], actor: $actor);

            $this->refreshCompletion($locked, $actor);

            return $record->fresh();
        });
    }

    public function refreshCompletion(TransportTransaction $transaction, User $actor): void
    {
        if ($transaction->status !== TransactionStatus::AwaitingAdministration
            || $transaction->loading_completed_at === null
            || ! $transaction->currentWeighing()->whereNotNull('gross_weight')->whereNotNull('net_weight')->exists()
            || ! $this->hasWaybill($transaction, includeArchivedDocuments: true)) {
            return;
        }

        $transaction->update([
            'status' => TransactionStatus::Completed,
            'completed_at' => now(),
            'completed_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->auditTrail->record('transport.completed', $transaction, [
            'transaction_number' => $transaction->transaction_number,
            'completion_requirements' => ['loading', 'gross_and_net_weight', 'surat_jalan'],
        ], actor: $actor);

        $this->vendorInvoiceAutomation->prepareForTransaction($transaction->fresh(), $actor);
    }

    public function requestWeighingCorrection(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $reason,
        User $actor,
    ): WeighingCorrectionRequest {
        return DB::transaction(function () use ($transaction, $record, $reason, $actor): WeighingCorrectionRequest {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::Approved) {
                throw ValidationException::withMessages([
                    'transaction' => 'Permintaan koreksi setelah persetujuan hanya tersedia untuk transaksi yang sudah disetujui.',
                ]);
            }

            if ($lockedRecord->transport_transaction_id !== $locked->id || $lockedRecord->status !== WeighingRecordStatus::Current) {
                throw ValidationException::withMessages([
                    'weighing_record' => 'Hasil timbang yang dipilih bukan hasil timbang aktif untuk transaksi ini.',
                ]);
            }

            if ($locked->correctionRequests()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'reason' => 'Masih ada permintaan koreksi yang menunggu keputusan Supervisor.',
                ]);
            }

            $request = $locked->correctionRequests()->create([
                'weighing_record_id' => $lockedRecord->id,
                'requested_by' => $actor->id,
                'request_reason' => $reason,
                'status' => 'pending',
            ]);

            $this->auditTrail->record('weighing.correction_requested', $request, [
                'transaction_number' => $locked->transaction_number,
                'weighing_record_id' => $lockedRecord->id,
                'reason' => $reason,
            ]);

            return $request;
        });
    }

    public function decideWeighingCorrection(
        WeighingCorrectionRequest $request,
        bool $approve,
        string $note,
        User $actor,
    ): void {
        abort_unless(
            $actor->role === Role::Supervisor
                && $actor->hasPermission($approve ? 'verification.approve' : 'verification.reject'),
            403,
        );

        DB::transaction(function () use ($request, $approve, $note, $actor): void {
            $correction = WeighingCorrectionRequest::whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $transaction = TransportTransaction::whereKey($correction->transport_transaction_id)->lockForUpdate()->firstOrFail();

            if ($correction->status !== 'pending' || $transaction->status !== TransactionStatus::Approved) {
                throw ValidationException::withMessages([
                    'correction' => 'Permintaan koreksi ini tidak lagi menunggu keputusan.',
                ]);
            }

            $correction->update([
                'status' => $approve ? 'approved' : 'rejected',
                'decided_by' => $actor->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ]);

            if ($approve) {
                $transaction->update([
                    'status' => TransactionStatus::AwaitingWeighing,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->auditTrail->record('weighing.correction_decided', $correction, [
                'transaction_number' => $transaction->transaction_number,
                'decision' => $correction->status,
                'note' => $note,
            ]);
        });
    }

    public function decideApproval(
        TransportTransaction $transaction,
        ApprovalDecision $decision,
        ?string $note,
        User $actor,
    ): Approval {
        $permission = match ($decision) {
            ApprovalDecision::Approved => 'verification.approve',
            ApprovalDecision::Rejected => 'verification.reject',
            ApprovalDecision::RevisionRequired => 'verification.revision',
        };
        abort_unless($actor->role === Role::Supervisor && $actor->hasPermission($permission), 403);

        return DB::transaction(function () use ($transaction, $decision, $note, $actor): Approval {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransactionStatus::AwaitingApproval) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi ini tidak sedang menunggu persetujuan.',
                ]);
            }

            if (in_array($decision, [ApprovalDecision::Rejected, ApprovalDecision::RevisionRequired], true) && blank($note)) {
                throw ValidationException::withMessages([
                    'note' => 'Catatan wajib diisi untuk penolakan atau permintaan revisi.',
                ]);
            }

            $weighing = $locked->currentWeighing()->first();

            if ($weighing === null || $weighing->gross_weight === null || $weighing->net_weight === null) {
                throw ValidationException::withMessages([
                    'transaction' => 'Penimbangan Tara dan Bruto harus lengkap sebelum keputusan dibuat.',
                ]);
            }

            if ($weighing->weighed_vehicle_id !== null
                && (int) $weighing->weighed_vehicle_id !== (int) $locked->vehicle_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Kendaraan pada hasil timbang berbeda dari kendaraan transaksi.',
                ]);
            }

            $latestDocumentIds = $locked->documents()
                ->selectRaw('MAX(id)')
                ->groupBy('document_type');

            if ($locked->documents()
                ->whereIn('id', $latestDocumentIds)
                ->where('verification_status', '!=', 'verified')
                ->exists()) {
                throw ValidationException::withMessages([
                    'documents' => 'Periksa seluruh dokumen terbaru yang telah diunggah sebelum mengambil keputusan.',
                ]);
            }

            $documentTonnage = $locked->document_tonnage;
            $difference = $documentTonnage === null
                ? null
                : $this->fromMilliUnits(
                    $this->toMilliUnits((string) $weighing->net_weight)
                    - $this->toMilliUnits((string) $documentTonnage),
                );

            $approval = $locked->approvals()->create([
                'weighing_record_id' => $weighing->id,
                'decision' => $decision,
                'actual_tonnage' => $weighing->net_weight,
                'document_tonnage' => $documentTonnage,
                'tonnage_difference' => $difference,
                'note' => $note,
                'decided_by' => $actor->id,
            ]);

            $status = match ($decision) {
                ApprovalDecision::Approved => TransactionStatus::Approved,
                ApprovalDecision::Rejected => TransactionStatus::Rejected,
                ApprovalDecision::RevisionRequired => TransactionStatus::RevisionRequired,
            };

            $locked->update([
                'status' => $status,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('approval.decided', $approval, [
                'transaction_number' => $locked->transaction_number,
                'decision' => $decision->value,
                'actual_tonnage' => $weighing->net_weight,
                'document_tonnage' => $documentTonnage,
                'tonnage_difference' => $difference,
                'note' => $note,
            ]);

            if ($decision === ApprovalDecision::Approved) {
                $this->vendorInvoiceAutomation->prepareForTransaction($locked->fresh(), $actor);
            }

            return $approval;
        });
    }

    public function verifyDocument(TransportDocument $document, bool $verified, ?string $note, User $actor): void
    {
        abort_unless(
            $actor->role === Role::Supervisor && $actor->hasPermission('documents.verify'),
            403,
        );

        DB::transaction(function () use ($document, $verified, $note, $actor): void {
            $lockedDocument = TransportDocument::whereKey($document->getKey())->lockForUpdate()->firstOrFail();
            $transaction = TransportTransaction::whereKey($lockedDocument->transport_transaction_id)->lockForUpdate()->firstOrFail();

            if (in_array($transaction->status, [
                TransactionStatus::Approved,
                TransactionStatus::Rejected,
                TransactionStatus::Cancelled,
            ], true)) {
                throw ValidationException::withMessages([
                    'document' => 'Dokumen transaksi yang disetujui atau dibatalkan tidak dapat diubah statusnya.',
                ]);
            }

            if ($lockedDocument->verification_status !== 'pending') {
                throw ValidationException::withMessages([
                    'document' => 'Dokumen ini sudah memiliki hasil pemeriksaan.',
                ]);
            }

            if (! TransportDocument::latestVersion()->whereKey($lockedDocument->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'document' => 'Dokumen ini bukan versi terbaru dan tidak dapat diperiksa.',
                ]);
            }

            if (! $verified && blank($note)) {
                throw ValidationException::withMessages([
                    'note' => 'Catatan wajib diisi jika dokumen ditandai perlu diperbaiki.',
                ]);
            }

            $lockedDocument->update([
                'verification_status' => $verified ? 'verified' : 'needs_revision',
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_note' => $note,
            ]);

            $this->auditTrail->record('document.verified', $lockedDocument, [
                'transaction_number' => $transaction->transaction_number,
                'verification_status' => $lockedDocument->verification_status,
                'note' => $note,
            ]);

            if ($verified) {
                $this->vendorInvoiceAutomation->prepareForTransaction(
                    $transaction->fresh(),
                    $actor,
                );
            }
        });
    }

    public function cancelTransaction(TransportTransaction $transaction, string $reason, User $actor): void
    {
        DB::transaction(function () use ($transaction, $reason, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [
                TransactionStatus::Scheduled,
                TransactionStatus::InTransit,
                TransactionStatus::RevisionRequired,
            ], true)) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi tidak dapat dibatalkan pada tahap saat ini.',
                ]);
            }

            $locked->update([
                'status' => TransactionStatus::Cancelled,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('transport.cancelled', $locked, [
                'transaction_number' => $locked->transaction_number,
            ], $reason, $actor);
        });
    }

    private function transition(
        TransportTransaction $transaction,
        User $actor,
        array $allowed,
        TransactionStatus $next,
        string $event,
        bool $requiresWaybill = false,
    ): void {
        DB::transaction(function () use ($transaction, $actor, $allowed, $next, $event, $requiresWaybill): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $allowed, true)) {
                throw ValidationException::withMessages([
                    'transaction' => 'Perubahan status tidak diizinkan dari tahap saat ini.',
                ]);
            }

            if ($requiresWaybill && ! $this->hasWaybill($locked)) {
                throw ValidationException::withMessages([
                    'document' => 'PDF Surat Jalan belum tersedia. Buat ulang PDF sebelum menandai kendaraan dalam perjalanan.',
                ]);
            }

            $locked->update([
                'status' => $next,
                'updated_by' => $actor->id,
            ]);
            $this->auditTrail->record($event, $locked, [
                'status' => $next->value,
            ], actor: $actor);
        });
    }

    private function hasWaybill(TransportTransaction $transaction, bool $includeArchivedDocuments = false): bool
    {
        $uploadedWaybills = $includeArchivedDocuments
            ? TransportDocument::query()
            : TransportDocument::latestVersion();

        return $this->generatedDocuments->exists($transaction, 'surat-jalan')
            || $uploadedWaybills
                ->where('transport_transaction_id', $transaction->id)
                ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
                ->exists();
    }

    private function toMilliUnits(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $whole * 1000) + (int) str_pad(substr($fraction, 0, 3), 3, '0');
    }

    private function fromMilliUnits(int $value): string
    {
        $absoluteValue = abs($value);
        $sign = $value < 0 ? '-' : '';

        return sprintf('%s%d.%03d', $sign, intdiv($absoluteValue, 1000), $absoluteValue % 1000);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordInitialEvidenceVersion(
        WeighingRecord $record,
        string $stage,
        array $data,
        User $actor,
    ): ?WeighingEvidenceVersion {
        if (! isset(
            $data['evidence_path'],
            $data['evidence_original_name'],
            $data['evidence_mime_type'],
            $data['evidence_file_size'],
        )) {
            return null;
        }

        return $record->evidenceVersions()->create([
            'stage' => $stage,
            'version' => 1,
            'original_name' => $data['evidence_original_name'],
            'storage_path' => $data['evidence_path'],
            'mime_type' => $data['evidence_mime_type'],
            'file_size' => $data['evidence_file_size'],
            'uploaded_by' => $actor->id,
        ]);
    }

    private function localDateTimeToUtc(mixed $value): Carbon
    {
        return ($value instanceof DateTimeInterface
            ? Carbon::instance($value)
            : Carbon::parse((string) $value, 'Asia/Jakarta'))
            ->utc();
    }

    /**
     * @return array<string, mixed>
     */
    private function safeTransactionSnapshot(TransportTransaction $transaction): array
    {
        return [
            'transaction_number' => $transaction->transaction_number,
            'iml_number' => $transaction->iml_number,
            'scheduled_at' => $transaction->scheduled_at?->toIso8601String(),
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'warehouse_id' => $transaction->warehouse_id,
            'document_tonnage' => $transaction->document_tonnage,
            'status' => $transaction->status->value,
        ];
    }
}
