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
    private const PUBLIC_VERIFICATION_BASE_URL = 'https://wastera.web.id';

    public function payload(TransportTransaction $transaction, string $documentType = 'iml'): string
    {
        $this->assertDocumentType($documentType);

        return self::PUBLIC_VERIFICATION_BASE_URL.'/verifikasi/dokumen/'
            .$transaction->qr_token.'/'.$documentType;
    }

    public function svg(TransportTransaction $transaction, string $documentType = 'iml'): string
    {
        return (new SvgWriter)->write($this->qrCode($transaction, $documentType))->getString();
    }

    public function dataUri(TransportTransaction $transaction, string $documentType = 'iml'): string
    {
        return (new SvgWriter)->write($this->qrCode($transaction, $documentType))->getDataUri();
    }

    public function documentPdf(TransportTransaction $transaction, string $documentType): string
    {
        $this->assertDocumentType($documentType);

        return Pdf::loadView('workspace.documents.transport', [
            'transaction' => $transaction->loadMissing([
                'vendor',
                'vehicle',
                'wasteType',
                'origin',
                'destination',
            ]),
            'documentType' => $documentType === 'iml' ? 'IML' : 'Surat Jalan',
            'qrCodeDataUri' => $this->dataUri($transaction, $documentType),
        ])->setPaper('a4')->output();
    }

    private function qrCode(TransportTransaction $transaction, string $documentType): QrCode
    {
        return new QrCode(
            data: $this->payload($transaction, $documentType),
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 20,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );
    }

    private function assertDocumentType(string $documentType): void
    {
        if (! in_array($documentType, ['iml', 'surat-jalan'], true)) {
            throw new \InvalidArgumentException('Unsupported transport document type.');
        }
    }
}
