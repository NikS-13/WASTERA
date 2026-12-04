<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeighingResultDocument extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'weighing_record_id',
        'stage',
        'version',
        'snapshot',
        'storage_path',
        'fingerprint',
        'pdf_sha256',
        'generated_by',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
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

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
