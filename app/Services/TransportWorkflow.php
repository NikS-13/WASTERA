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

            if ($locked->weighingRecords()->exists()
                && ((int) ($data['vendor_id'] ?? $locked->vendor_id) !== (int) $locked->vendor_id
                    || (int) ($data['vehicle_id'] ?? $locked->vehicle_id) !== (int) $locked->vehicle_id)) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'Vendor dan kendaraan tidak dapat diubah setelah penimbangan tercatat. Buat transaksi baru atau ajukan koreksi timbang melalui Supervisor.',
                ]);
            }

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
                || ! $locked->currentWeighing()
                    ->whereNotNull('tare_weighed_at')
                    ->whereNotNull('tare_verified_at')
                    ->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Pemuatan hanya dapat ditandai selesai setelah hasil Tara diverifikasi Petugas Timbang.',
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

            $this->assertWeighingOperator($actor);
            $tareInput = (string) $data['tare_weight'];
            if (! is_numeric($tareInput) || (float) $tareInput < 0) {
                throw ValidationException::withMessages([
                    'tare_weight' => 'Tara tidak boleh bernilai negatif.',
                ]);
            }
            $tare = $this->toMilliUnits($tareInput);
            $recordedAt = now('Asia/Jakarta')->utc()->startOfSecond();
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
                'weighed_at' => $recordedAt,
                'tare_weighed_at' => $recordedAt,
                'ticket_reference' => null,
                'tare_ticket_reference' => null,
                'evidence_path' => $data['evidence_path'],
                'tare_evidence_path' => $data['evidence_path'],
                'weighed_by' => $actor->id,
                'tare_weighed_by' => $actor->id,
                'status' => WeighingRecordStatus::Current,
            ]);
            $evidenceVersion = $this->recordInitialEvidenceVersion($record, 'tare', $data, $actor);

            $locked->update([
                'status' => TransactionStatus::AwaitingTareVerification,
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
                'role' => $actor->role->value,
                'status_before' => TransactionStatus::AwaitingWeighing->value,
                'status_after' => TransactionStatus::AwaitingTareVerification->value,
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

            if ($record === null
                || $record->tare_weighed_at === null
                || $record->tare_verified_at === null
                || (int) $record->weighed_vehicle_id !== (int) $locked->vehicle_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Catatan Tara aktif harus diverifikasi Petugas Timbang sebelum Bruto dicatat.',
                ]);
            }

            if ($locked->loading_completed_at === null) {
                throw ValidationException::withMessages([
                    'transaction' => 'Pemuatan limbah harus ditandai selesai sebelum penimbangan Bruto.',
                ]);
            }

            $this->assertWeighingOperator($actor);
            $grossInput = (string) $data['gross_weight'];
            if (! is_numeric($grossInput) || (float) $grossInput < 0) {
                throw ValidationException::withMessages([
                    'gross_weight' => 'Bruto tidak boleh bernilai negatif.',
                ]);
            }
            $gross = $this->toMilliUnits($grossInput);
            $tare = $this->toMilliUnits((string) $record->tare_weight);

            if ($gross < $tare) {
                throw ValidationException::withMessages([
                    'gross_weight' => 'Bruto tidak boleh lebih kecil daripada Tara.',
                ]);
            }

            $recordedAt = now('Asia/Jakarta')->utc()->startOfSecond();
            $record->update([
                'gross_weight' => $this->fromMilliUnits($gross),
                'net_weight' => $this->fromMilliUnits($gross - $tare),
                'gross_weighed_at' => $recordedAt,
                'weighed_at' => $recordedAt,
                'gross_ticket_reference' => null,
                'ticket_reference' => null,
                'gross_evidence_path' => $data['evidence_path'],
                'evidence_path' => $data['evidence_path'],
                'gross_weighed_by' => $actor->id,
                'weighed_by' => $actor->id,
                'gross_verified_at' => null,
                'gross_verified_by' => null,
            ]);
            $evidenceVersion = $this->recordInitialEvidenceVersion($record, 'gross', $data, $actor);

            $locked->update([
                'status' => TransactionStatus::AwaitingGrossVerification,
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
                'role' => $actor->role->value,
            ], actor: $actor);

            return $record->fresh();
        });
    }

    public function verifyTare(TransportTransaction $transaction, WeighingRecord $record, User $actor): void
    {
        $this->assertWeighingOperator($actor);

        DB::transaction(function () use ($transaction, $record, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedRecord->transport_transaction_id !== $locked->id
                || $lockedRecord->status !== WeighingRecordStatus::Current
                || $lockedRecord->tare_weight === null
                || $lockedRecord->tare_weighed_at === null
                || $lockedRecord->tare_verified_at !== null
                || ! in_array($locked->status, [
                    TransactionStatus::AwaitingTareVerification,
                    TransactionStatus::AwaitingLoading,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingAdministration,
                    TransactionStatus::Completed,
                    TransactionStatus::AwaitingApproval,
                ], true)) {
                throw ValidationException::withMessages([
                    'weighing_record' => 'Hasil Tara tidak berada pada tahap verifikasi Petugas Timbang.',
                ]);
            }

            $before = $locked->status;
            $lockedRecord->update([
                'tare_verified_at' => now('Asia/Jakarta')->utc(),
                'tare_verified_by' => $actor->id,
            ]);
            $nextStatus = match (true) {
                $lockedRecord->gross_weight !== null => TransactionStatus::AwaitingGrossVerification,
                $locked->loading_completed_at !== null => TransactionStatus::AwaitingGrossWeighing,
                default => TransactionStatus::AwaitingLoading,
            };
            $locked->update([
                'status' => $nextStatus,
                'completed_at' => null,
                'completed_by' => null,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.tare_verified', $lockedRecord, [
                'transaction_number' => $locked->transaction_number,
                'tare_weight' => $lockedRecord->tare_weight,
                'verified_by' => $actor->id,
                'role' => $actor->role->value,
                'status_before' => $before->value,
                'status_after' => $nextStatus->value,
            ], actor: $actor);
        });
    }

    public function verifyGross(TransportTransaction $transaction, WeighingRecord $record, User $actor): void
    {
        $this->assertWeighingOperator($actor);

        DB::transaction(function () use ($transaction, $record, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedRecord->transport_transaction_id !== $locked->id
                || $lockedRecord->status !== WeighingRecordStatus::Current
                || $lockedRecord->tare_verified_at === null
                || $lockedRecord->gross_weight === null
                || $lockedRecord->net_weight === null
                || $lockedRecord->gross_weighed_at === null
                || $lockedRecord->gross_verified_at !== null
                || ! in_array($locked->status, [
                    TransactionStatus::AwaitingGrossVerification,
                    TransactionStatus::AwaitingAdministration,
                    TransactionStatus::Completed,
                    TransactionStatus::AwaitingApproval,
                ], true)) {
                throw ValidationException::withMessages([
                    'weighing_record' => 'Hasil Bruto belum lengkap atau tidak berada pada tahap verifikasi Petugas Timbang.',
                ]);
            }

            $before = $locked->status;
            $lockedRecord->update([
                'gross_verified_at' => now('Asia/Jakarta')->utc(),
                'gross_verified_by' => $actor->id,
            ]);
            $locked->update([
                'status' => TransactionStatus::AwaitingApproval,
                'completed_at' => null,
                'completed_by' => null,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.gross_verified', $lockedRecord, [
                'transaction_number' => $locked->transaction_number,
                'tare_weight' => $lockedRecord->tare_weight,
                'gross_weight' => $lockedRecord->gross_weight,
                'net_weight' => $lockedRecord->net_weight,
                'verified_by' => $actor->id,
                'role' => $actor->role->value,
                'status_before' => $before->value,
                'status_after' => TransactionStatus::AwaitingApproval->value,
            ], actor: $actor);
        });
    }

    public function verifySupervisorStage(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
        User $actor,
    ): void {
        abort_unless(
            $actor->role === Role::Supervisor && $actor->hasPermission('verification.approve'),
            403,
        );
        if (! in_array($stage, ['tare', 'gross'], true)) {
            throw ValidationException::withMessages(['stage' => 'Tahap timbang tidak valid.']);
        }

        DB::transaction(function () use ($transaction, $record, $stage, $actor): void {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $verifiedAtField = $stage.'_verified_at';
            $weightField = $stage.'_weight';
            $weighedAtField = $stage.'_weighed_at';

            if ($lockedRecord->transport_transaction_id !== $locked->id
                || $lockedRecord->status !== WeighingRecordStatus::Current
                || $locked->status !== TransactionStatus::ReverificationRequired
                || $lockedRecord->{$weightField} === null
                || $lockedRecord->{$weighedAtField} === null
                || $lockedRecord->{$verifiedAtField} !== null
                || ($stage === 'gross' && (
                    $lockedRecord->tare_verified_at === null
                    || $lockedRecord->net_weight === null
                ))) {
                throw ValidationException::withMessages([
                    'weighing_record' => 'Nilai timbang tidak berada pada tahap verifikasi Supervisor.',
                ]);
            }

            $before = $locked->status;
            $lockedRecord->update([
                $verifiedAtField => now('Asia/Jakarta')->utc(),
                $stage.'_verified_by' => $actor->id,
            ]);
            $nextStatus = $lockedRecord->tare_verified_at !== null
                && $lockedRecord->gross_weight !== null
                && $lockedRecord->gross_verified_at !== null
                ? TransactionStatus::AwaitingApproval
                : TransactionStatus::ReverificationRequired;
            $locked->update([
                'status' => $nextStatus,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.'.$stage.'_verified', $lockedRecord, [
                'transaction_number' => $locked->transaction_number,
                'tare_weight' => $lockedRecord->tare_weight,
                'gross_weight' => $lockedRecord->gross_weight,
                'net_weight' => $lockedRecord->net_weight,
                'verified_by' => $actor->id,
                'role' => $actor->role->value,
                'status_before' => $before->value,
                'status_after' => $nextStatus->value,
            ], actor: $actor);
        });
    }

    public function correctWeighing(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
        string $weight,
        string $reason,
        User $actor,
        bool $webRevision = false,
    ): WeighingRecord {
        if (! in_array($stage, ['tare', 'gross'], true)) {
            throw ValidationException::withMessages(['stage' => 'Tahap timbang tidak valid.']);
        }

        if (! $webRevision && mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan koreksi wajib diisi minimal 5 karakter.']);
        }

        $isSupervisor = $actor->role === Role::Supervisor
            && $actor->hasPermission('verification.approve');
        $isWeigher = $actor->role === Role::Weighing
            && $actor->hasPermission('weighing.record');
        abort_unless($isSupervisor || $isWeigher, 403);

        return DB::transaction(function () use ($transaction, $record, $stage, $weight, $reason, $actor, $isSupervisor, $webRevision): WeighingRecord {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedRecord = WeighingRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedRecord->transport_transaction_id !== $locked->id
                || $lockedRecord->status !== WeighingRecordStatus::Current) {
                throw ValidationException::withMessages([
                    'weighing_record' => 'Hasil timbang yang dipilih bukan hasil aktif pada transaksi ini.',
                ]);
            }

            if ($webRevision) {
                if (! in_array($locked->status, [
                    TransactionStatus::AwaitingTareVerification,
                    TransactionStatus::AwaitingLoading,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingGrossVerification,
                    TransactionStatus::AwaitingApproval,
                    TransactionStatus::RevisionRequired,
                    TransactionStatus::SupervisorRejected,
                    TransactionStatus::ReverificationRequired,
                    TransactionStatus::Approved,
                    TransactionStatus::AwaitingAdministration,
                    TransactionStatus::Completed,
                ], true)) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Hasil timbang tidak dapat direvisi pada status transaksi saat ini.',
                    ]);
                }
            } elseif ($isSupervisor) {
                if (! in_array($locked->status, [
                    TransactionStatus::AwaitingApproval,
                    TransactionStatus::Approved,
                    TransactionStatus::ReverificationRequired,
                ], true)) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Supervisor hanya dapat mengoreksi hasil timbang yang sedang atau sudah disetujui.',
                    ]);
                }
            } elseif (! in_array($locked->status, [
                TransactionStatus::AwaitingTareVerification,
                TransactionStatus::AwaitingGrossVerification,
                TransactionStatus::AwaitingApproval,
                TransactionStatus::SupervisorRejected,
            ], true) && ! $this->isLegacyUnverifiedStage($locked, $lockedRecord, $stage)) {
                throw ValidationException::withMessages([
                    'transaction' => 'Petugas Timbang hanya dapat mengoreksi hasil yang menunggu verifikasi atau dikembalikan Supervisor.',
                ]);
            }

            $field = $stage.'_weight';
            $timestampField = $stage.'_weighed_at';
            if ($lockedRecord->{$timestampField} === null || $lockedRecord->{$field} === null) {
                throw ValidationException::withMessages([
                    $field => 'Tahap timbang yang dipilih belum pernah dicatat.',
                ]);
            }

            $oldValue = (string) $lockedRecord->{$field};
            if (! is_numeric($weight) || (float) $weight < 0) {
                throw ValidationException::withMessages([
                    $field => 'Berat timbang tidak boleh bernilai negatif.',
                ]);
            }
            $newMilli = $this->toMilliUnits($weight);
            $otherStage = $stage === 'tare' ? 'gross' : 'tare';
            if ($stage === 'gross' && $lockedRecord->tare_weight === null) {
                throw ValidationException::withMessages([
                    'tare_weight' => 'Tara harus tersedia sebelum Bruto dikoreksi.',
                ]);
            }
            $otherValue = $this->toMilliUnits((string) $lockedRecord->{$otherStage.'_weight'});
            if ($stage === 'gross' && $newMilli < $otherValue) {
                throw ValidationException::withMessages(['gross_weight' => 'Bruto tidak boleh lebih kecil daripada Tara.']);
            }
            if ($stage === 'tare'
                && $lockedRecord->gross_weight !== null
                && $newMilli > $this->toMilliUnits((string) $lockedRecord->gross_weight)) {
                throw ValidationException::withMessages(['tare_weight' => 'Tara tidak boleh lebih besar daripada Bruto.']);
            }

            $beforeStatus = $locked->status;
            $updates = [
                $field => $this->fromMilliUnits($newMilli),
                'net_weight' => $stage === 'tare'
                    ? ($lockedRecord->gross_weight === null
                        ? null
                        : $this->fromMilliUnits($this->toMilliUnits((string) $lockedRecord->gross_weight) - $newMilli))
                    : $this->fromMilliUnits($newMilli - $otherValue),
                $stage.'_corrected_at' => now('Asia/Jakarta')->utc(),
                $stage.'_corrected_by' => $actor->id,
            ];

            if ($webRevision) {
                if ($stage === 'tare') {
                    $updates['tare_verified_at'] = null;
                    $updates['tare_verified_by'] = null;
                    $updates['gross_verified_at'] = null;
                    $updates['gross_verified_by'] = null;
                } else {
                    $updates['gross_verified_at'] = null;
                    $updates['gross_verified_by'] = null;
                }
            } elseif (! $isSupervisor) {
                if ($stage === 'tare') {
                    $updates['tare_verified_at'] = null;
                    $updates['tare_verified_by'] = null;
                    $updates['gross_verified_at'] = null;
                    $updates['gross_verified_by'] = null;
                } else {
                    $updates['gross_verified_at'] = null;
                    $updates['gross_verified_by'] = null;
                }
            }

            $lockedRecord->update($updates);
            if ($webRevision && $isSupervisor) {
                $nextStatus = TransactionStatus::ReverificationRequired;
            } elseif ($webRevision) {
                $nextStatus = $stage === 'tare' || $lockedRecord->tare_verified_at === null
                    ? TransactionStatus::AwaitingTareVerification
                    : TransactionStatus::AwaitingGrossVerification;
            } elseif ($isSupervisor) {
                $nextStatus = TransactionStatus::ReverificationRequired;
            } else {
                $nextStatus = $stage === 'tare'
                    ? TransactionStatus::AwaitingTareVerification
                    : TransactionStatus::AwaitingGrossVerification;
            }
            $locked->update([
                'status' => $nextStatus,
                'completed_at' => null,
                'completed_by' => null,
                'updated_by' => $actor->id,
            ]);

            $this->auditTrail->record('weighing.value_corrected', $lockedRecord, [
                'transaction_number' => $locked->transaction_number,
                'stage' => $stage,
                'old_value' => $oldValue,
                'new_value' => $lockedRecord->{$field},
                'weighed_at_unchanged' => $lockedRecord->{$timestampField}?->toIso8601String(),
                'corrected_at' => $lockedRecord->{$stage.'_corrected_at'}?->toIso8601String(),
                'corrected_by' => $actor->id,
                'role' => $actor->role->value,
                'status_before' => $beforeStatus->value,
                'status_after' => $nextStatus->value,
            ], reason: $webRevision ? null : trim($reason), actor: $actor);

            return $lockedRecord->fresh();
        });
    }

    public function reviseWeighing(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
        string $weight,
        User $actor,
    ): WeighingRecord {
        return $this->correctWeighing($transaction, $record, $stage, $weight, '', $actor, true);
    }

    public function refreshCompletion(TransportTransaction $transaction, User $actor): void
    {
        if ($transaction->status !== TransactionStatus::AwaitingAdministration
            || ! $transaction->currentWeighing()
                ->whereNotNull('gross_weight')
                ->whereNotNull('net_weight')
                ->whereNotNull('tare_verified_at')
                ->whereNotNull('gross_verified_at')
                ->exists()) {
            return;
        }

        $transaction->update([
            'status' => TransactionStatus::AwaitingApproval,
            'updated_by' => $actor->id,
        ]);

        $this->auditTrail->record('transport.awaiting_supervisor_approval', $transaction, [
            'transaction_number' => $transaction->transaction_number,
            'completion_requirements' => ['tare_verification', 'gross_verification', 'supervisor_approval'],
        ], actor: $actor);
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
        bool $requireWeighingVerification = false,
        bool $requireDecisionNote = true,
        bool $prepareVendorInvoice = true,
    ): Approval {
        $permission = match ($decision) {
            ApprovalDecision::Approved => 'verification.approve',
            ApprovalDecision::Rejected => 'verification.reject',
            ApprovalDecision::RevisionRequired => 'verification.revision',
        };
        abort_unless($actor->role === Role::Supervisor && $actor->hasPermission($permission), 403);

        return DB::transaction(function () use ($transaction, $decision, $note, $actor, $requireWeighingVerification, $requireDecisionNote, $prepareVendorInvoice): Approval {
            $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [
                TransactionStatus::AwaitingApproval,
                TransactionStatus::ReverificationRequired,
            ], true)) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi ini tidak sedang menunggu persetujuan atau verifikasi ulang.',
                ]);
            }

            if ($requireDecisionNote
                && in_array($decision, [ApprovalDecision::Rejected, ApprovalDecision::RevisionRequired], true)
                && blank($note)) {
                throw ValidationException::withMessages([
                    'note' => 'Catatan wajib diisi untuk penolakan atau permintaan revisi.',
                ]);
            }

            $weighing = $locked->currentWeighing()->first();

            $verificationRequired = $requireWeighingVerification
                || $locked->status !== TransactionStatus::ReverificationRequired;

            if ($weighing === null
                || $weighing->gross_weight === null
                || $weighing->net_weight === null
                || ($verificationRequired
                    && ($weighing->tare_verified_at === null || $weighing->gross_verified_at === null))) {
                throw ValidationException::withMessages([
                    'transaction' => $requireWeighingVerification
                        ? 'Tara dan Bruto terbaru harus diverifikasi sebelum keputusan dibuat.'
                        : 'Tara dan Bruto harus lengkap serta diverifikasi Petugas Timbang sebelum keputusan dibuat.',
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
                ApprovalDecision::Rejected => TransactionStatus::SupervisorRejected,
                ApprovalDecision::RevisionRequired => TransactionStatus::SupervisorRejected,
            };

            $locked->update([
                'status' => $status,
                'completed_at' => $decision === ApprovalDecision::Approved ? now() : null,
                'completed_by' => $decision === ApprovalDecision::Approved ? $actor->id : null,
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

            if ($decision === ApprovalDecision::Approved && $prepareVendorInvoice) {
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

    private function isLegacyUnverifiedStage(
        TransportTransaction $transaction,
        WeighingRecord $record,
        string $stage,
    ): bool {
        if ($stage === 'tare') {
            return $record->tare_verified_at === null
                && in_array($transaction->status, [
                    TransactionStatus::AwaitingLoading,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingAdministration,
                    TransactionStatus::Completed,
                    TransactionStatus::AwaitingApproval,
                ], true);
        }

        return $record->gross_weight !== null
            && $record->gross_verified_at === null
            && in_array($transaction->status, [
                TransactionStatus::AwaitingAdministration,
                TransactionStatus::Completed,
                TransactionStatus::AwaitingApproval,
            ], true);
    }

    private function assertWeighingOperator(User $actor): void
    {
        abort_unless(
            $actor->role === Role::Weighing && $actor->hasPermission('weighing.record'),
            403,
        );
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
