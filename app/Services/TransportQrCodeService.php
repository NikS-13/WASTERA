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

    public function dataUri(TransportTransaction $transaction): string
    {
        return (new SvgWriter)->write($this->qrCode($transaction))->getDataUri();
    }

    public function documentPdf(
        TransportTransaction $transaction,
        string $documentType,
        ?array $documentSnapshot = null,
    ): string {
        $this->assertDocumentType($documentType);
        $documentSnapshot ??= app(TransportSnapshotService::class)->resolve($transaction);

        return Pdf::loadView('workspace.documents.transport', [
            'transaction' => $transaction,
            'documentSnapshot' => $documentSnapshot,
            'documentType' => $documentType === 'iml' ? 'IML' : 'Surat Jalan',
            'qrCodeDataUri' => $documentType === 'iml' ? $this->dataUri($transaction) : null,
        ])->setPaper('a4')->output();
    }

    private function qrCode(TransportTransaction $transaction): QrCode
    {
        return new QrCode(
            data: $this->payload($transaction, 'iml'),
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
