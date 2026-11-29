<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\VendorBankAccount;
use App\Models\VendorInvoice;
use App\Models\VendorInvoicePayment;
use App\Services\AuditTrail;
use App\Services\XenditPayoutGateway;
use App\Services\XenditPayoutStatusSynchronizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class XenditPayoutController extends Controller
{
    public function webhook(
        Request $request,
        XenditPayoutStatusSynchronizer $statusSynchronizer,
    ): JsonResponse {
        $webhookToken = (string) config('services.xendit.webhook_token');

        if ($webhookToken === '') {
            return response()->json(['message' => 'Webhook belum dikonfigurasi.'], 503);
        }

        if (! hash_equals($webhookToken, (string) $request->header('x-callback-token'))) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $data = $request->input('data');

        if (! is_array($data)) {
            return response()->json(['message' => 'Payload webhook tidak valid.'], 400);
        }

        $providerStatus = strtoupper((string) ($data['status'] ?? ''));
        $providerStatus = $providerStatus !== ''
            ? $providerStatus
            : $this->statusFromEvent((string) $request->input('event'));
        $payoutId = is_string($data['payout_id'] ?? null) ? $data['payout_id'] : null;
        $referenceId = is_string($data['reference_id'] ?? null) ? $data['reference_id'] : null;

        if ($providerStatus === '' || ($payoutId === null && $referenceId === null)) {
            return response()->json(['message' => 'Data status payout tidak lengkap.'], 400);
        }

        if (! $statusSynchronizer->supportsStatus($providerStatus)) {
            return response()->json(['received' => true, 'ignored' => true], 202);
        }

        $payment = $this->findPayment($payoutId, $referenceId);

        if ($payment === null) {
            return response()->json(['received' => true, 'ignored' => true], 202);
        }

        $statusSynchronizer->applyStatus($payment, $providerStatus, $payoutId, $data);

        return response()->json(['received' => true]);
    }

    public function approve(
        Request $request,
        VendorInvoice $invoice,
        VendorInvoicePayment $payment,
        XenditPayoutGateway $xendit,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($payment->vendor_invoice_id === $invoice->id, 404);
        abort_unless($payment->payment_provider === 'xendit', 404);
        abort_unless(
            $request->user()->role->value === 'supervisor'
                && $request->user()->hasPermission('verification.approve'),
            403,
        );

        if (! $xendit->isReady()) {
            return back()->withErrors(['xendit' => 'Fitur transfer belum siap. Konfigurasi Xendit tidak lengkap.']);
        }

        $approval = DB::transaction(function () use ($invoice, $payment, $request, $auditTrail): array {
            $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedPayment->vendor_invoice_id === $invoice->id, 404);
            abort_unless($lockedPayment->payment_provider === 'xendit', 404);

            if (
                $lockedPayment->approval_status !== 'awaiting_approval'
                || $lockedPayment->status !== 'processing'
                || $lockedPayment->provider_status !== 'AWAITING_APPROVAL'
            ) {
                throw ValidationException::withMessages([
                    'xendit' => 'Permintaan ini sudah diproses atau tidak menunggu persetujuan pembayaran.',
                ]);
            }

            $lockedInvoice = VendorInvoice::query()
                ->whereKey($lockedPayment->vendor_invoice_id)
                ->lockForUpdate()
                ->firstOrFail();
            $bankAccount = VendorBankAccount::query()
                ->whereKey($lockedPayment->vendor_bank_account_id)
                ->where('vendor_id', $lockedInvoice->vendor_id)
                ->lockForUpdate()
                ->first();

            if ($bankAccount === null) {
                throw ValidationException::withMessages([
                    'xendit' => 'Rekening tujuan tidak tersedia atau bukan milik vendor invoice. Persetujuan tidak diproses.',
                ]);
            }

            if (! $bankAccount->is_active) {
                throw ValidationException::withMessages([
                    'xendit' => 'Rekening tujuan sudah tidak aktif. Persetujuan tidak diproses.',
                ]);
            }

            $accountNumberData = $bankAccount->accountNumberData();

            if ($accountNumberData['status'] === 'unreadable') {
                throw ValidationException::withMessages([
                    'xendit' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer disetujui.',
                ]);
            }

            if ($accountNumberData['status'] !== 'readable') {
                throw ValidationException::withMessages([
                    'xendit' => 'Nomor rekening vendor belum tersedia. Persetujuan tidak diproses.',
                ]);
            }

            $lockedPayment->update([
                'approval_status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
                'provider_status' => 'REQUESTING',
            ]);
            $auditTrail->record('vendor_invoice.xendit_payout_approved', $lockedPayment, [
                'approved_by' => $request->user()->id,
                'provider_status' => 'REQUESTING',
            ], null, $request->user());

            return [
                'payment' => $lockedPayment,
                'invoice' => $lockedInvoice,
                'bank_account' => $bankAccount,
            ];
        });

        $payment = $approval['payment'];
        $invoice = $approval['invoice']->loadMissing('vendor', 'transactions');
        $bankAccount = $approval['bank_account'];

        try {
            $response = $xendit->createPayout(
                $payment->fresh(),
                $invoice,
                $bankAccount,
                (string) $payment->provider_source_of_fund,
                (string) $payment->provider_purpose_code,
            );
        } catch (ConnectionException) {
            DB::transaction(function () use ($payment, $auditTrail, $request): void {
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedPayment->update(['provider_status' => 'UNKNOWN']);
                $auditTrail->record('vendor_invoice.xendit_payout_uncertain', $lockedPayment, [
                    'provider_status' => 'UNKNOWN',
                    'reference_id' => $lockedPayment->payment_reference,
                ], 'Persetujuan diberikan, tetapi koneksi terputus sebelum instruksi dapat dipastikan.', $request->user());
            });

            return back()->withErrors([
                'xendit' => 'Persetujuan tersimpan, tetapi koneksi terputus dan hasil belum dapat dipastikan. Jangan mengirim ulang.',
            ]);
        }

        $responseData = $response->json();
        $payoutId = is_array($responseData) && is_string($responseData['payout_id'] ?? null)
            ? $responseData['payout_id']
            : null;
        $providerStatus = is_array($responseData) && is_string($responseData['status'] ?? null)
            ? strtoupper($responseData['status'])
            : 'UNKNOWN';

        if ($response->successful() && $payoutId !== null) {
            DB::transaction(function () use ($payment, $payoutId, $providerStatus, $auditTrail, $request): void {
                $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedPayment->update([
                    'provider_reference' => $payoutId,
                    'provider_status' => preg_match('/^[A-Z0-9_]{1,64}$/', $providerStatus) === 1
                        ? $providerStatus
                        : 'UNKNOWN',
                ]);
                $auditTrail->record('vendor_invoice.xendit_payout_sent', $lockedPayment, [
                    'provider_reference' => $payoutId,
                    'provider_status' => $lockedPayment->provider_status,
                ], null, $request->user());
            });

            return back()->with('status', 'Persetujuan diberikan dan instruksi transfer dikirim ke Xendit. Status akhir menunggu konfirmasi resmi.');
        }

        $errorCode = is_array($responseData) && is_string($responseData['error_code'] ?? null)
            && preg_match('/^[A-Z0-9_]{1,100}$/', $responseData['error_code']) === 1
            ? $responseData['error_code']
            : 'HTTP_'.$response->status();
        $validationFields = is_array($responseData)
            ? $xendit->validationFieldPaths($responseData['errors'] ?? null)
            : [];
        $validationMessage = $errorCode === 'API_VALIDATION_ERROR'
            ? ($validationFields === []
                ? 'Respons validasi Xendit tidak memuat path field yang aman untuk ditampilkan.'
                : 'Periksa data transfer pada: '.implode(', ', $validationFields).'.')
            : 'Persetujuan diberikan, tetapi Xendit menolak instruksi transfer.';
        $auditProperties = ['failure_code' => $errorCode];

        if ($errorCode === 'API_VALIDATION_ERROR' && is_array($responseData)) {
            $auditProperties['validation_response_shape'] = $xendit->validationResponseShape($responseData);
        }

        DB::transaction(function () use ($payment, $errorCode, $validationMessage, $auditProperties, $auditTrail, $request): void {
            $lockedPayment = VendorInvoicePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedPayment->update([
                'status' => 'failed',
                'provider_status' => 'FAILED',
                'provider_failure_code' => $errorCode,
                'administrative_note' => $validationMessage,
            ]);
            $auditTrail->record(
                'vendor_invoice.xendit_payout_rejected',
                $lockedPayment,
                $auditProperties,
                null,
                $request->user(),
            );
        });

        return back()->withErrors([
            'xendit' => $validationMessage.' ('.$errorCode.').',
        ]);
    }

    public function refresh(
        Request $request,
        VendorInvoice $invoice,
        VendorInvoicePayment $payment,
        XenditPayoutStatusSynchronizer $statusSynchronizer,
    ): RedirectResponse {
        abort_unless($payment->vendor_invoice_id === $invoice->id, 404);
        abort_unless($payment->payment_provider === 'xendit', 404);

        $errorMessage = $statusSynchronizer->refresh($payment, $request->user());

        if ($errorMessage !== null) {
            return back()->withErrors(['xendit' => $errorMessage]);
        }

        return back()->with('status', 'Status transfer berhasil diperbarui.');
    }

    private function findPayment(?string $payoutId, ?string $referenceId): ?VendorInvoicePayment
    {
        $query = VendorInvoicePayment::query()->where('payment_provider', 'xendit');

        if ($payoutId !== null) {
            $payment = (clone $query)->where('provider_reference', $payoutId)->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        if ($referenceId !== null) {
            return $query->where('payment_reference', $referenceId)->first();
        }

        return null;
    }

    private function statusFromEvent(string $event): string
    {
        return match ($event) {
            'v3_payout.succeeded' => 'SUCCEEDED',
            'v3_payout.failed' => 'FAILED',
            'v3_payout.reversed' => 'REVERSED',
            'v3_payout.rejected' => 'REJECTED',
            'v3_payout.pending_compliance' => 'PENDING_COMPLIANCE_ASSESSMENT',
            default => '',
        };
    }
}
