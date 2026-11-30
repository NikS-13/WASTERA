<?php

namespace App\Services;

use App\Models\TransportTransaction;
use Dompdf\Exception as PdfGenerationException;
use Endroid\QrCode\Exception\ValidationException as QrCodeValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

class GeneratedTransportDocumentService
{
    private const DOCUMENT_TYPES = ['iml', 'surat-jalan'];

    public function __construct(private readonly TransportQrCodeService $qrCodeService) {}

    /**
     * @return list<string>
     */
    public function generateForTransaction(TransportTransaction $transaction): array
    {
        $failures = [];

        foreach (self::DOCUMENT_TYPES as $documentType) {
            try {
                $this->generate($transaction, $documentType);
            } catch (PdfGenerationException|QrCodeValidationException|FilesystemException|RuntimeException $exception) {
                $this->logFailure($transaction, $documentType, $exception);
                $failures[] = $documentType;
            }
        }

        return $failures;
    }

    public function regenerate(TransportTransaction $transaction, string $documentType): bool
    {
        $this->assertDocumentType($documentType);

        try {
            $this->generate($transaction, $documentType);

            return true;
        } catch (PdfGenerationException|QrCodeValidationException|FilesystemException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return false;
        }
    }

    public function exists(TransportTransaction $transaction, string $documentType): bool
    {
        $this->assertDocumentType($documentType);

        try {
            return Storage::disk('transport_documents')->exists($this->path($transaction, $documentType));
        } catch (FilesystemException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return false;
        }
    }

    public function contents(TransportTransaction $transaction, string $documentType): string
    {
        $this->assertDocumentType($documentType);

        if (! $this->exists($transaction, $documentType)) {
            if (! $this->regenerate($transaction, $documentType)) {
                abort(503, 'Dokumen PDF belum tersedia. Silakan coba pembuatan ulang.');
            }
        }

        try {
            return Storage::disk('transport_documents')->get($this->path($transaction, $documentType));
        } catch (FilesystemException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            abort(503, 'Dokumen PDF belum dapat dibaca. Silakan coba pembuatan ulang.');
        }
    }

    private function generate(TransportTransaction $transaction, string $documentType): void
    {
        $this->assertDocumentType($documentType);
        $pdf = $this->qrCodeService->documentPdf($transaction, $documentType);
        $stored = Storage::disk('transport_documents')->put(
            $this->path($transaction, $documentType),
            $pdf,
        );

        if (! $stored) {
            throw new RuntimeException('Generated transport document could not be stored.');
        }
    }

    private function path(TransportTransaction $transaction, string $documentType): string
    {
        return 'generated/'.$transaction->getKey().'/'.$documentType.'.pdf';
    }

    private function assertDocumentType(string $documentType): void
    {
        if (! in_array($documentType, self::DOCUMENT_TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported generated transport document type.');
        }
    }

    private function logFailure(
        TransportTransaction $transaction,
        string $documentType,
        Throwable $exception,
    ): void {
        Log::error('Generated transport document could not be created.', [
            'transaction_id' => $transaction->getKey(),
            'document_type' => $documentType,
            'exception' => $exception::class,
        ]);
    }
}
