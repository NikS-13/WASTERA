<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeighingCorrectionRequest extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'weighing_record_id',
        'requested_by',
        'request_reason',
        'status',
        'decided_by',
        'decision_note',
        'decided_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransportTransaction::class, 'transport_transaction_id');
    }

    public function weighingRecord(): BelongsTo
    {
        return $this->belongsTo(WeighingRecord::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
