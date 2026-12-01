<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Services\GeneratedTransportDocumentService;
use Illuminate\Http\Response;

class TransportQrController extends Controller
{
    public function document(
        TransportTransaction $transaction,
        string $type,
        GeneratedTransportDocumentService $generatedDocuments,
    ): Response {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);

        $filename = str($type)->slug().'-'.$transaction->transaction_number.'.pdf';

        return response($generatedDocuments->contents($transaction, $type), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(
        TransportTransaction $transaction,
        string $type,
        GeneratedTransportDocumentService $generatedDocuments,
    ): Response {
        abort_unless(in_array($type, ['iml', 'surat-jalan'], true), 404);

        $filename = str($type)->slug().'-'.$transaction->transaction_number.'.pdf';

        return response($generatedDocuments->contents($transaction, $type), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
