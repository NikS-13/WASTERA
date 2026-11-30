<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Services\GeneratedTransportDocumentService;
use Illuminate\View\View;

class TransportDocumentVerificationController extends Controller
{
    public function __invoke(
        string $token,
        string $type,
        GeneratedTransportDocumentService $generatedDocuments,
    ): View {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);

        $transaction = TransportTransaction::query()
            ->with(['vehicle', 'wasteType', 'origin', 'destination'])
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

        return view('guest_public.documents.transport-verification', [
            'transaction' => $isValid ? $transaction : null,
            'documentType' => $type === 'iml' ? 'IML' : 'Surat Jalan',
            'isValid' => $isValid,
            'invalidReason' => $invalidReason,
        ]);
    }
}
