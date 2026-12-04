<?php

namespace App\Services;

use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VendorInvoiceAutomationService
{
    public function __construct(private readonly AuditTrail $auditTrail) {}

    public function prepareForTransaction(TransportTransaction $transaction, ?User $actor = null): ?VendorInvoice
    {
        if (! $transaction->isReadyForVendorInvoice()) {
            return null;
        }

        $waybill = TransportDocument::query()
            ->where('transport_transaction_id', $transaction->id)
            ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
            ->latestVersion()
            ->where('verification_status', 'verified')
            ->first();

        $weighing = $transaction->currentWeighing()
            ->whereNotNull('gross_weight')
            ->whereNotNull('net_weight')
            ->first();

        if ($waybill === null || $weighing === null || $weighing->net_weight === null) {
            return null;
        }

        if ($transaction->vendorInvoices()
            ->whereNotIn('vendor_invoices.status', ['cancelled', 'paid'])
            ->exists()) {
            return null;
        }

        $scheduledDate = $transaction->scheduled_at->timezone('Asia/Jakarta')->toDateString();
        $rate = VendorRate::query()
            ->where('vendor_id', $transaction->vendor_id)
            ->where('waste_type_id', $transaction->waste_type_id)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $scheduledDate)
            ->where(function ($query) use ($scheduledDate): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $scheduledDate);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($rate === null) {
            return null;
        }

        return DB::transaction(function () use ($transaction, $rate, $actor): ?VendorInvoice {
            $lockedTransaction = TransportTransaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedTransaction->isReadyForVendorInvoice()) {
                return null;
            }

            $existing = $lockedTransaction->vendorInvoices()
                ->whereNotIn('vendor_invoices.status', ['cancelled', 'paid'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $approvedWeighing = $lockedTransaction->currentWeighing()
                ->whereNotNull('gross_weight')
                ->whereNotNull('net_weight')
                ->first();
            $approvedWaybill = TransportDocument::query()
                ->where('transport_transaction_id', $lockedTransaction->id)
                ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
                ->latestVersion()
                ->where('verification_status', 'verified')
                ->first();

            if ($approvedWeighing === null || $approvedWaybill === null) {
                return null;
            }

            $netWeight = (string) $approvedWeighing->net_weight;
            $netMilli = $this->toMilliUnits($netWeight);
            $rateCents = $this->toCents((string) $rate->rate);
            $billedCents = (int) round(($netMilli * $rateCents) / 1000);

            if ($billedCents <= 0) {
                throw new \RuntimeException('Tarif vendor menghasilkan total invoice yang tidak valid.');
            }

            $invoiceNumber = $this->uniqueInvoiceNumber();
            $invoice = VendorInvoice::create([
                'vendor_id' => $lockedTransaction->vendor_id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => $lockedTransaction->scheduled_at->timezone('Asia/Jakarta')->toDateString(),
                'due_date' => null,
                'total_amount' => $this->centsToAmount($billedCents),
                'status' => 'under_review',
                'source' => 'automatic',
                'prepared_at' => now(),
                'vendor_confirmation_status' => 'pending',
                'administrative_note' => 'Invoice disiapkan otomatis dari tarif vendor aktif dan berat Netto hasil penimbangan yang terverifikasi.',
                'recorded_by' => $actor?->id ?? $lockedTransaction->completed_by ?? $lockedTransaction->created_by,
            ]);

            $invoice->transactions()->attach($lockedTransaction->id, [
                'service_cost' => $this->centsToAmount($billedCents),
                'billed_amount' => $this->centsToAmount($billedCents),
                'tariff_rate' => number_format((float) $rate->rate, 2, '.', ''),
                'tariff_effective_from' => $rate->effective_from->toDateString(),
                'net_weight' => $netWeight,
            ]);

            $this->auditTrail->record('vendor_invoice.automatically_prepared', $invoice, [
                'invoice_number' => $invoiceNumber,
                'transport_transaction_id' => $lockedTransaction->id,
                'transaction_number' => $lockedTransaction->transaction_number,
                'vendor_id' => $lockedTransaction->vendor_id,
                'waste_type_id' => $lockedTransaction->waste_type_id,
                'tariff_rate' => $rate->rate,
                'tariff_effective_from' => $rate->effective_from->toDateString(),
                'net_weight' => $netWeight,
                'total_amount' => $invoice->total_amount,
                'waybill_document_id' => $approvedWaybill->id,
            ], 'Disiapkan otomatis; menunggu konfirmasi sebagai tagihan resmi vendor.', $actor);

            return $invoice;
        });
    }

    private function uniqueInvoiceNumber(): string
    {
        do {
            $candidate = 'INV-WST-'.$this->nowJakarta()->format('Ym').'-'.Str::upper(Str::random(8));
        } while (VendorInvoice::query()->where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    private function nowJakarta()
    {
        return now('Asia/Jakarta');
    }

    private function toCents(string $amount): int
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim($amount));
        $parts = explode('.', $normalized, 2);
        $whole = preg_replace('/\D/', '', $parts[0] ?: '0') ?: '0';
        $fraction = substr(($parts[1] ?? '').str_pad('', 2, '0'), 0, 2);

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function toMilliUnits(string $amount): int
    {
        $normalized = str_replace(',', '.', $amount);
        $parts = explode('.', $normalized, 2);
        $whole = preg_replace('/\D/', '', $parts[0] ?: '0') ?: '0';
        $fraction = str_pad(substr($parts[1] ?? '', 0, 3), 3, '0');

        return ((int) $whole * 1000) + (int) $fraction;
    }

    private function centsToAmount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
