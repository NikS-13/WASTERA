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
        string $token,
        GeneratedTransportDocumentService $generatedDocuments,
    ): Response {
        $transaction = TransportTransaction::query()
            ->where('qr_token', $token)
            ->first();

        abort_if(
            $transaction === null
            || in_array($transaction->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true)
            || ! is_string($transaction->iml_number)
            || preg_match('/\A[0-9]{8}\z/', $transaction->iml_number) !== 1
            || $transaction->iml_recorded_at === null,
            404,
        );

        $filename = 'iml-'.$transaction->iml_number.'.pdf';
        $pdf = $generatedDocuments->contents($transaction, 'iml');
        abort_if(in_array($transaction->fresh()->status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true), 404);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
