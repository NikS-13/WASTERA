<?php

namespace App\Services;

use App\Models\TransportTransaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\SvgWriter;

class TransportQrCodeService
{
    public function payload(TransportTransaction $transaction): string
    {
        return route('qr-scan.index', [
            'code' => 'WASTERA:1:'.$transaction->qr_token,
        ]);
    }

    public function svg(TransportTransaction $transaction): string
    {
        return (new SvgWriter)->write($this->qrCode($transaction))->getString();
    }

    public function dataUri(TransportTransaction $transaction): string
    {
        return (new SvgWriter)->write($this->qrCode($transaction))->getDataUri();
    }

    public function documentPdf(TransportTransaction $transaction, string $documentType): string
    {
        return Pdf::loadView('workspace.documents.transport', [
            'transaction' => $transaction->loadMissing([
                'vendor',
                'vehicle',
                'wasteType',
                'origin',
                'destination',
            ]),
            'documentType' => $documentType,
            'qrCodeDataUri' => $this->dataUri($transaction),
        ])->setPaper('a4')->output();
    }

    private function qrCode(TransportTransaction $transaction): QrCode
    {
        return new QrCode(
            data: $this->payload($transaction),
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );
    }
}
