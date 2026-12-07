<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\WeighingRecordStatus;
use App\Services\GeneratedTransportDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TransportTransaction extends Model
{
    protected $fillable = [
        'transaction_number',
        'iml_number',
        'iml_recorded_at',
        'iml_recorded_by',
        'arrived_at',
        'arrived_by',
        'arrival_delay_minutes',
        'loading_completed_at',
        'loading_completed_by',
        'completed_at',
        'completed_by',
        'scheduled_at',
        'vendor_id',
        'vehicle_id',
        'driver_id',
        'waste_type_id',
        'origin_location_id',
        'destination_location_id',
        'warehouse_id',
        'document_snapshot',
        'document_tonnage',
        'status',
        'created_by',
        'updated_by',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $transaction): void {
            $transaction->qr_token = bin2hex(random_bytes(32));
        });
    }

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'iml_recorded_at' => 'datetime',
            'arrived_at' => 'datetime',
            'arrival_delay_minutes' => 'integer',
            'loading_completed_at' => 'datetime',
            'completed_at' => 'datetime',
            'document_tonnage' => 'decimal:3',
            'document_snapshot' => 'array',
            'status' => TransactionStatus::class,
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function wasteType(): BelongsTo
    {
        return $this->belongsTo(WasteType::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function imlRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'iml_recorded_by');
    }

    public function arrivalRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'arrived_by');
    }

    public function loadingCompleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'loading_completed_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function weighingRecords(): HasMany
    {
        return $this->hasMany(WeighingRecord::class);
    }

    public function currentWeighing(): HasOne
    {
        return $this->hasOne(WeighingRecord::class)->where('status', WeighingRecordStatus::Current->value)->latestOfMany('version');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransportDocument::class);
    }

    public function latestDocuments(): HasMany
    {
        return $this->hasMany(TransportDocument::class)->latestVersion();
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function correctionRequests(): HasMany
    {
        return $this->hasMany(WeighingCorrectionRequest::class);
    }

    public function weighingResultDocuments(): HasMany
    {
        return $this->hasMany(WeighingResultDocument::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function vendorInvoices(): BelongsToMany
    {
        return $this->belongsToMany(VendorInvoice::class, 'vendor_invoice_transactions')
            ->withPivot([
                'id',
                'legacy_invoice_id',
                'service_cost',
                'billed_amount',
                'weighing_record_id',
                'vendor_rate_id',
                'tariff_rate',
                'tariff_effective_from',
                'tare_weight',
                'gross_weight',
                'net_weight',
                'tariff_calculated_amount',
            ])
            ->withTimestamps();
    }

    public function isEditableByOperational(): bool
    {
        return in_array($this->status, [
            TransactionStatus::Scheduled,
            TransactionStatus::RevisionRequired,
        ], true);
    }

    public function isReadyForVendorInvoice(): bool
    {
        $statusReady = $this->status === TransactionStatus::Approved;

        $weighing = $this->currentWeighing()
            ->whereNotNull('gross_weight')
            ->whereNotNull('net_weight')
            ->first();
        $weighingReady = $weighing !== null
            && $this->approvals()
                ->where('weighing_record_id', $weighing->id)
                ->where('decision', 'approved')
                ->exists();

        $waybillVerified = $this->documents()
            ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
            ->latestVersion()
            ->where('verification_status', 'verified')
            ->exists();
        $generatedWaybillAvailable = app(GeneratedTransportDocumentService::class)
            ->exists($this, 'surat-jalan');

        return $statusReady && $weighingReady && ($waybillVerified || $generatedWaybillAvailable);
    }
}
