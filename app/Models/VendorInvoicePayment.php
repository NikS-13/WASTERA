<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorInvoicePayment extends Model
{
    protected $fillable = [
        'vendor_invoice_id',
        'vendor_bank_account_id',
        'amount',
        'status',
        'payment_reference',
        'paid_at',
        'evidence_path',
        'original_name',
        'evidence_version',
        'evidence_sha256',
        'payment_provider',
        'provider_reference',
        'provider_idempotency_key',
        'provider_status',
        'provider_failure_code',
        'provider_source_of_fund',
        'provider_purpose_code',
        'approval_status',
        'approved_at',
        'approved_by',
        'recorded_by',
        'administrative_note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(VendorInvoice::class, 'vendor_invoice_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function vendorBankAccount(): BelongsTo
    {
        return $this->belongsTo(VendorBankAccount::class);
    }
}
