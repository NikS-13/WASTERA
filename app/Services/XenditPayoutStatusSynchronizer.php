<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorInvoicePayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class XenditPayoutStatusSynchronizer
{
    public function __construct(
        private XenditPayoutGateway $xendit,
        private AuditTrail $auditTrail,
    ) {}

    public function supportsStatus(string $providerStatus): bool
    {
        return $this->localStatus($providerStatus) !== null;
    }

    public function refresh(VendorInvoicePayment $payment, ?User $actor = null): ?string
    {
        if (! $this->xendit->isReady()) {
            return 'Pembaruan status belum tersedia. Hubungi administrator sistem.';
        }

        if ($payment->provider_reference === null) {
            return 'Referensi transfer belum tersedia. Jangan kirim ulang; tunggu pembaruan status.';
        }

        try {
            $response = $this->xendit->retrievePayout($payment->provider_reference);
        } catch (ConnectionException) {
            return 'Status belum dapat diperbarui karena koneksi bermasalah. Riwayat pembayaran tetap tersimpan.';
        }

        if (! $response->successful()) {
            $errorCode = $response->json('error_code');
            $safeCode = is_string($errorCode) && preg_match('/^[A-Z0-9_]{1,100}$/', $errorCode) === 1
                ? $errorCode
                : 'HTTP_'.$response->status();

            return 'Status transfer belum dapat diperbarui ('.$safeCode.'). Status invoice tidak diubah.';
        }

        $payout = $response->json();
        $providerStatus = is_array($payout) && is_string($payout['status'] ?? null)
            ? strtoupper($payout['status'])
            : '';

        if ($providerStatus === '' || $this->localStatus($providerStatus) === null) {
            return 'Status transfer belum dikenali. Status invoice tidak diubah.';
        }

        $payoutId = is_array($payout) && is_string($payout['payout_id'] ?? null)
            ? $payout['payout_id']
            : $payment->provider_reference;

        $this->applyStatus($payment, $providerStatus, $payoutId, $payout, $actor);

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function applyStatus(
        VendorInvoicePayment $payment,
        string $providerStatus,
        ?string $payoutId,
        array $data,
        ?User $actor = null,
    ): void {
        $localStatus = $this->localStatus($providerStatus);

        if ($localStatus === null) {
            return;
        }

        DB::transaction(function () use ($payment, $providerStatus, $payoutId, $data, $actor, $localStatus): void {
            VendorInvoice::query()->whereKey($payment->vendor_invoice_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->payment_provider !== 'xendit') {
                return;
            }

            $currentStatus = $lockedPayment->provider_status;
            if ($this->isTerminal($currentStatus) && ! ($currentStatus === 'SUCCEEDED' && $providerStatus === 'REVERSED')) {
                return;
            }

            if ($currentStatus === $providerStatus) {
                return;
            }

            $before = $lockedPayment->only(['status', 'provider_status', 'provider_reference', 'provider_failure_code', 'paid_at']);
            $failureCode = is_string($data['failure_code'] ?? null)
                ? Str::limit($data['failure_code'], 100, '')
                : null;
            $lockedPayment->update([
                'status' => $localStatus,
                'provider_status' => $providerStatus,
                'provider_reference' => $payoutId ?? $lockedPayment->provider_reference,
                'provider_failure_code' => $failureCode,
                'paid_at' => $localStatus === 'paid' ? today() : null,
            ]);

            $this->auditTrail->record('vendor_invoice.xendit_payout_status_updated', $lockedPayment, [
                'before' => $before,
                'after' => $lockedPayment->only(['status', 'provider_status', 'provider_reference', 'provider_failure_code', 'paid_at']),
            ], null, $actor);
        });

        $this->storeSuccessfulPayoutEvidence($payment, $actor);
    }

    private function storeSuccessfulPayoutEvidence(VendorInvoicePayment $payment, ?User $actor): void
    {
        $payment->refresh();

        if (
            $payment->payment_provider !== 'xendit'
            || $payment->status !== 'paid'
            || $payment->provider_status !== 'SUCCEEDED'
            || $payment->evidence_path !== null
        ) {
            return;
        }

        $payment->loadMissing(['invoice.vendor', 'vendorBankAccount']);
        $contents = Pdf::loadView('petugas_operasional.invoices.xendit-payment-receipt', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'bankAccount' => $payment->vendorBankAccount,
            'bankOptions' => $this->xendit->indonesiaBankOptions(),
            'generatedAt' => now('Asia/Jakarta'),
        ])->setPaper('a4', 'portrait')->output();
        $path = 'vendor-invoice-payments/'.$payment->vendor_invoice_id.'/xendit-transfer-'.$payment->id.'-'.Str::uuid().'.pdf';

        if (! Storage::disk('transport_documents')->put($path, $contents)) {
            throw new RuntimeException('Bukti transfer Xendit tidak berhasil disimpan.');
        }

        $evidenceHash = hash('sha256', $contents);

        try {
            $stored = DB::transaction(function () use ($payment, $path, $evidenceHash, $actor): bool {
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if (
                    $lockedPayment->payment_provider !== 'xendit'
                    || $lockedPayment->status !== 'paid'
                    || $lockedPayment->provider_status !== 'SUCCEEDED'
                    || $lockedPayment->evidence_path !== null
                ) {
                    return false;
                }

                $fileName = 'bukti-transfer-xendit-'.$lockedPayment->id.'.pdf';
                $lockedPayment->update([
                    'evidence_path' => $path,
                    'original_name' => $fileName,
                    'evidence_version' => 1,
                    'evidence_sha256' => $evidenceHash,
                ]);
                $this->auditTrail->record('vendor_invoice.xendit_receipt_generated', $lockedPayment, [
                    'evidence_version' => $lockedPayment->evidence_version,
                    'evidence_sha256' => $lockedPayment->evidence_sha256,
                ], null, $actor);

                return true;
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($path);

            throw $exception;
        }

        if (! $stored) {
            Storage::disk('transport_documents')->delete($path);
        }
    }

    private function localStatus(string $providerStatus): ?string
    {
        return match ($providerStatus) {
            'SUCCEEDED' => 'paid',
            'FAILED', 'REJECTED', 'COMPLIANCE_REJECTED', 'CANCELLED', 'EXPIRED', 'REVERSED' => 'failed',
            'ACCEPTED', 'PENDING_COMPLIANCE', 'PENDING_COMPLIANCE_ASSESSMENT', 'ROUTING', 'REQUESTED', 'READY', 'LOCKED' => 'processing',
            default => null,
        };
    }

    private function isTerminal(?string $providerStatus): bool
    {
        return in_array($providerStatus, [
            'SUCCEEDED',
            'FAILED',
            'REJECTED',
            'COMPLIANCE_REJECTED',
            'CANCELLED',
            'EXPIRED',
            'REVERSED',
        ], true);
    }
}
