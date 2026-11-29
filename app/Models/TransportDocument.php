<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportDocument extends Model
{
    protected $fillable = [
        'transport_transaction_id',
        'document_type',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
        'uploaded_by',
        'archived_at',
        'archived_by',
        'verified_by',
        'verified_at',
        'verification_status',
        'verification_note',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'archived_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }

    public function scopeLatestVersion(Builder $query): Builder
    {
        return $query
            ->whereNull('transport_documents.archived_at')
            ->whereRaw(
                'transport_documents.id = (SELECT MAX(latest_documents.id) FROM transport_documents AS latest_documents WHERE latest_documents.transport_transaction_id = transport_documents.transport_transaction_id AND latest_documents.document_type = transport_documents.document_type AND latest_documents.archived_at IS NULL)',
            );
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransportTransaction::class, 'transport_transaction_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
