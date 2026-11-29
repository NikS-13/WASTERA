<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Services\TransportQrCodeService;
use Illuminate\Http\Response;

class TransportQrController extends Controller
{
    public function image(
        TransportTransaction $transaction,
        TransportQrCodeService $qrCodeService,
    ): Response {
        return response($qrCodeService->svg($transaction), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function document(
        TransportTransaction $transaction,
        string $type,
        TransportQrCodeService $qrCodeService,
    ): Response {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);

        $documentType = $type === 'iml' ? 'IML' : 'Surat Jalan';
        $filename = str($type)->slug().'-'.$transaction->transaction_number.'.pdf';

        return response($qrCodeService->documentPdf($transaction, $documentType), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
