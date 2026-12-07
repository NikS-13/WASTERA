<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorInvoicePayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

class XenditPayoutDispatcher
{
    public function __construct(
        private readonly XenditPayoutGateway $xendit,
        private readonly XenditPayoutStatusSynchronizer $statusSynchronizer,
        private readonly AuditTrail $auditTrail,
    ) {}

    /**
     * @return array{successful: bool, message: string}
     */
    public function dispatch(VendorInvoicePayment $payment, User $actor): array
    {
        $payment->loadMissing(['invoice.vendor', 'invoice.transactions', 'vendorBankAccount']);
        $invoice = $payment->invoice;
        $bankAccount = $payment->vendorBankAccount;

        if ($invoice === null || $bankAccount === null) {
            return [
                'successful' => false,
                'message' => 'Invoice atau rekening tujuan tidak tersedia. Transfer tidak dikirim.',
            ];
        }

        try {
            $response = $this->xendit->createPayout(
                $payment->fresh(),
                $invoice,
                $bankAccount,
                (string) $payment->provider_source_of_fund,
                (string) $payment->provider_purpose_code,
            );
        } catch (ConnectionException) {
            DB::transaction(function () use ($payment, $actor): void {
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedPayment->update(['provider_status' => 'UNKNOWN']);
                $this->auditTrail->record('vendor_invoice.xendit_payout_uncertain', $lockedPayment, [
                    'provider_status' => 'UNKNOWN',
                    'reference_id' => $lockedPayment->payment_reference,
                ], 'Koneksi terputus sebelum hasil instruksi transfer dapat dipastikan.', $actor);
            });

            return [
                'successful' => false,
                'message' => 'Koneksi ke Xendit terputus dan status transfer belum dapat dipastikan. Jangan kirim ulang; periksa status transfer terlebih dahulu.',
            ];
        }

        $responseData = $response->json();
        $payoutId = is_array($responseData) && is_string($responseData['payout_id'] ?? null)
            ? $responseData['payout_id']
            : null;
        $providerStatus = is_array($responseData) && is_string($responseData['status'] ?? null)
            ? strtoupper($responseData['status'])
            : 'UNKNOWN';

        if ($response->successful() && $payoutId !== null) {
            DB::transaction(function () use ($payment, $payoutId, $providerStatus, $actor): void {
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedPayment->update([
                    'provider_reference' => $payoutId,
                    'provider_status' => preg_match('/^[A-Z0-9_]{1,64}$/', $providerStatus) === 1
                        ? $providerStatus
                        : 'UNKNOWN',
                ]);
                $this->auditTrail->record('vendor_invoice.xendit_payout_sent', $lockedPayment, [
                    'provider_reference' => $payoutId,
                    'provider_status' => $lockedPayment->provider_status,
                ], null, $actor);
            });

            if ($this->statusSynchronizer->supportsStatus($providerStatus)) {
                $this->statusSynchronizer->applyStatus(
                    $payment,
                    $providerStatus,
                    $payoutId,
                    is_array($responseData) ? $responseData : [],
                    $actor,
                );
            }

            return [
                'successful' => true,
                'message' => 'Instruksi transfer dikirim ke Xendit. Riwayat pembayaran sudah dicatat dan menunggu konfirmasi status akhir.',
            ];
        }

        $errorCode = is_array($responseData) && is_string($responseData['error_code'] ?? null)
            && preg_match('/^[A-Z0-9_]{1,100}$/', $responseData['error_code']) === 1
            ? $responseData['error_code']
            : 'HTTP_'.$response->status();
        $validationFields = is_array($responseData)
            ? $this->xendit->validationFieldPaths($responseData['errors'] ?? null)
            : [];
        $validationMessage = $errorCode === 'API_VALIDATION_ERROR'
            ? ($validationFields === []
                ? 'Respons validasi Xendit tidak menyertakan rincian field yang aman untuk ditampilkan.'
                : 'Periksa data transfer pada: '.implode(', ', $validationFields).'.')
            : 'Xendit menolak instruksi transfer.';
        $auditProperties = ['failure_code' => $errorCode];

        if ($errorCode === 'API_VALIDATION_ERROR' && is_array($responseData)) {
            $auditProperties['validation_response_shape'] = $this->xendit->validationResponseShape($responseData);
        }

        DB::transaction(function () use ($payment, $errorCode, $validationMessage, $auditProperties, $actor): void {
            $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedPayment->update([
                'status' => 'failed',
                'provider_status' => 'FAILED',
                'provider_failure_code' => $errorCode,
                'administrative_note' => $validationMessage,
            ]);
            $this->auditTrail->record(
                'vendor_invoice.xendit_payout_rejected',
                $lockedPayment,
                $auditProperties,
                null,
                $actor,
            );
        });

        return [
            'successful' => false,
            'message' => $validationMessage.' ('.$errorCode.').',
        ];
    }
}
