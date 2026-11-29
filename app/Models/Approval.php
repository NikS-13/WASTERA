<?php

namespace App\Models;

use App\Enums\ApprovalDecision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'weighing_record_id',
        'decision',
        'actual_tonnage',
        'document_tonnage',
        'tonnage_difference',
        'note',
        'decided_by',
    ];

    protected function casts(): array
    {
        return [
            'decision' => ApprovalDecision::class,
            'actual_tonnage' => 'decimal:3',
            'document_tonnage' => 'decimal:3',
            'tonnage_difference' => 'decimal:3',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
