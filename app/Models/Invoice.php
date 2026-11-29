<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'invoice_number',
        'invoice_date',
        'service_cost',
        'billed_amount',
        'payment_status',
        'payment_reference',
        'paid_at',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'paid_at' => 'date',
            'service_cost' => 'decimal:2',
            'billed_amount' => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransportTransaction::class, 'transport_transaction_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
