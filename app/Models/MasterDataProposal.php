<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MasterDataProposal extends Model
{
    protected $fillable = [
        'submitted_by',
        'category',
        'type',
        'target_id',
        'proposed_data',
        'reason',
        'submitted_at',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_reason',
        'processed_at',
        'processed_resource',
        'processed_record_id',
    ];

    protected function casts(): array
    {
        return [
            'proposed_data' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            'vendors' => 'Vendor',
            'vehicles' => 'Kendaraan',
            'locations' => 'Lokasi',
            'waste-types' => 'Barang/Material',
            'vendor-rates' => 'Tarif vendor',
            default => 'Data referensi',
        };
    }

    public function typeLabel(): string
    {
        return $this->type === 'update' ? 'Perubahan' : 'Penambahan';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            default => 'Menunggu Persetujuan',
        };
    }
}
