<?php

namespace App\Models;

use App\Enums\WeighingRecordStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeighingRecord extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'version',
        'weighed_vehicle_id',
        'gross_weight',
        'tare_weight',
        'net_weight',
        'weighed_at',
        'tare_weighed_at',
        'gross_weighed_at',
        'ticket_reference',
        'tare_ticket_reference',
        'gross_ticket_reference',
        'evidence_path',
        'tare_evidence_path',
        'gross_evidence_path',
        'weighed_by',
        'tare_weighed_by',
        'gross_weighed_by',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'gross_weight' => 'decimal:3',
            'tare_weight' => 'decimal:3',
            'net_weight' => 'decimal:3',
            'weighed_at' => 'datetime',
            'tare_weighed_at' => 'datetime',
            'gross_weighed_at' => 'datetime',
            'status' => WeighingRecordStatus::class,
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransportTransaction::class, 'transport_transaction_id');
    }

    public function weigher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'weighed_by');
    }

    public function tareWeigher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tare_weighed_by');
    }

    public function grossWeigher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gross_weighed_by');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'weighed_vehicle_id');
    }

    public function correctionRequests(): HasMany
    {
        return $this->hasMany(WeighingCorrectionRequest::class);
    }

    public function evidenceVersions(): HasMany
    {
        return $this->hasMany(WeighingEvidenceVersion::class);
    }
}
