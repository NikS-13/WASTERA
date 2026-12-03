<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Services\GeneratedTransportDocumentService;
use App\Services\TransportSnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TransportDocumentVerificationController extends Controller
{
    public function __invoke(
        Request $request,
        string $token,
        string $type,
        GeneratedTransportDocumentService $generatedDocuments,
        TransportSnapshotService $transportSnapshots,
    ): View|RedirectResponse {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);

        $transaction = TransportTransaction::query()
            ->with(['vendor', 'vehicle', 'wasteType', 'origin', 'destination'])
            ->where('qr_token', $token)
            ->first();

        $invalidReason = null;
        $isValid = $transaction !== null;

        if (! $transaction) {
            $invalidReason = 'QR tidak dikenal atau transaksi tidak ditemukan.';
        } elseif (in_array($transaction->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true)) {
            $isValid = false;
            $invalidReason = 'Dokumen tidak berlaku karena transaksi dibatalkan atau ditolak.';
        } elseif ($type === 'iml' && (
            ! is_string($transaction->iml_number)
            || preg_match('/\A[0-9]{8}\z/', $transaction->iml_number) !== 1
            || $transaction->iml_recorded_at === null
        )) {
            $isValid = false;
            $invalidReason = 'Dokumen IML belum diterbitkan atau tidak berlaku.';
        } elseif (! $generatedDocuments->exists($transaction, $type)) {
            $isValid = false;
            $invalidReason = 'Dokumen PDF belum tersedia sehingga belum dapat diverifikasi.';
        }

        $user = $request->user();
        $tabContext = $request->attributes->get('tab_auth_context');
        $canOpenWeighingStage = $transaction !== null && (
            $transaction->status === TransactionStatus::AwaitingWeighing
            || ($transaction->status === TransactionStatus::AwaitingGrossWeighing
                && $transaction->currentWeighing()
                    ->whereNotNull('tare_weight')
                    ->whereNotNull('tare_weighed_at')
                    ->exists())
        );

        if (
            $isValid
            && $type === 'iml'
            && $user?->role === Role::Weighing
            && $user->is_active
            && $user->hasPermission('weighing.record')
            && $canOpenWeighingStage
        ) {
            return redirect()->route('weighing.create', [
                'transaction' => $transaction,
                'context' => $tabContext,
            ]);
        }

        return view('guest_public.documents.transport-verification', [
            'transaction' => $isValid ? $transaction : null,
            'documentSnapshot' => $isValid && $transaction !== null
                ? $transportSnapshots->resolve($transaction)
                : null,
            'documentType' => $type === 'iml' ? 'IML' : 'Surat Jalan',
            'isValid' => $isValid,
            'invalidReason' => $invalidReason,
        ]);
    }

    public function downloadIml(
        Request $request,
        string $token,
        GeneratedTransportDocumentService $generatedDocuments,
    ): Response {
        $transaction = TransportTransaction::query()
            ->where('qr_token', $token)
            ->first();

        if (
            $transaction === null
            || in_array($transaction->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true)
            || ! is_string($transaction->iml_number)
            || preg_match('/\A[0-9]{8}\z/', $transaction->iml_number) !== 1
            || $transaction->iml_recorded_at === null
            || ! $generatedDocuments->exists($transaction, 'iml')
        ) {
            return response(
                'Dokumen IML tidak ditemukan atau tidak memenuhi syarat verifikasi publik.',
                404,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        $filename = 'iml-'.$transaction->iml_number.'.pdf';

        try {
            $pdf = $generatedDocuments->contents($transaction, 'iml');
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 503) {
                throw $exception;
            }

            return response(
                'PDF IML belum dapat dibuat atau dibaca. Silakan kembali ke halaman verifikasi dan coba lagi.',
                503,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        $freshTransaction = $transaction->fresh();
        if (
            $freshTransaction === null
            || in_array($freshTransaction->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true)
            || $freshTransaction->iml_number !== $transaction->iml_number
            || $freshTransaction->iml_recorded_at === null
        ) {
            return response(
                'Dokumen IML tidak ditemukan atau tidak memenuhi syarat verifikasi publik.',
                404,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('inline') ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
