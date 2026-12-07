<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorInvoice extends Model
{
    protected $fillable = [
        'vendor_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'total_amount',
        'status',
        'source',
        'prepared_at',
        'vendor_confirmation_status',
        'vendor_confirmed_at',
        'vendor_confirmed_by',
        'administrative_note',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'total_amount' => 'decimal:2',
            'prepared_at' => 'datetime',
            'vendor_confirmed_at' => 'datetime',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function transactions(): BelongsToMany
    {
        return $this->belongsToMany(TransportTransaction::class, 'vendor_invoice_transactions')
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

    public function payments(): HasMany
    {
        return $this->hasMany(VendorInvoicePayment::class);
    }

    public function documentVersions(): HasMany
    {
        return $this->hasMany(VendorInvoiceDocumentVersion::class);
    }

    public function getPaidAmountAttribute(): string
    {
        $paidAmount = $this->relationLoaded('payments')
            ? $this->payments->where('status', 'paid')->sum(fn (VendorInvoicePayment $payment): float => (float) $payment->amount)
            : $this->payments()->where('status', 'paid')->sum('amount');

        return number_format((float) $paidAmount, 2, '.', '');
    }

    public function getOutstandingAmountAttribute(): ?string
    {
        if ($this->total_amount === null) {
            return null;
        }

        return number_format(max(0, (float) $this->total_amount - (float) $this->paid_amount), 2, '.', '');
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'cancelled') {
            return 'Dibatalkan';
        }

        if ($this->source === 'automatic' && $this->vendor_confirmation_status === 'pending') {
            return 'Siap dibuatkan invoice · menunggu konfirmasi vendor';
        }

        if ($this->source === 'automatic' && $this->vendor_confirmation_status === 'confirmed' && $this->status === 'under_review') {
            return 'Menunggu pemeriksaan invoice';
        }

        if ($this->status === 'paid' && $this->total_amount === null) {
            return 'Lunas (catatan lama)';
        }

        $paidAmount = (float) $this->paid_amount;
        $totalAmount = (float) $this->total_amount;

        if ($this->total_amount !== null && $totalAmount > 0 && $paidAmount >= $totalAmount) {
            return 'Lunas';
        }

        $hasProcessingPayment = $this->relationLoaded('payments')
            ? $this->payments->contains(fn (VendorInvoicePayment $payment): bool => $payment->status === 'processing')
            : $this->payments()->where('status', 'processing')->exists();

        $isOverdue = (
            $this->due_date !== null
            && $this->due_date->isBefore(today())
            && $this->total_amount !== null
            && $totalAmount > $paidAmount
        );

        if ($isOverdue) {
            return $hasProcessingPayment ? 'Terlambat · pembayaran diproses' : 'Terlambat';
        }

        if ($hasProcessingPayment) {
            return 'Pembayaran diproses';
        }

        if ($paidAmount > 0) {
            return 'Dibayar sebagian';
        }

        $hasFailedPayment = $this->relationLoaded('payments')
            ? $this->payments->contains(fn (VendorInvoicePayment $payment): bool => $payment->status === 'failed')
            : $this->payments()->where('status', 'failed')->exists();

        if ($hasFailedPayment) {
            return 'Gagal/tertunda';
        }

        return match ($this->status) {
            'under_review' => 'Menunggu pemeriksaan',
            'awaiting_payment' => 'Menunggu pembayaran',
            'unrecorded' => 'Belum ada invoice',
            default => 'Invoice diterima',
        };
    }
}
