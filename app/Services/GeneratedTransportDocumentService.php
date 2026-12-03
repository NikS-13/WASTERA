<?php

namespace App\Services;

use App\Models\TransportTransaction;
use Dompdf\Exception as PdfGenerationException;
use Endroid\QrCode\Exception\ValidationException as QrCodeValidationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use JsonException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

class GeneratedTransportDocumentService
{
    private const DOCUMENT_TYPES = ['iml', 'surat-jalan'];

    private const PRESENTATION_VERSION = 1;

    private const DOCUMENT_RELATIONS = [
        'vendor',
        'vehicle',
        'driver',
        'wasteType',
        'origin.company',
        'destination.company',
        'warehouse.company',
    ];

    private readonly TransportSnapshotService $transportSnapshots;

    public function __construct(
        private readonly TransportQrCodeService $qrCodeService,
        ?TransportSnapshotService $transportSnapshots = null,
    ) {
        $this->transportSnapshots = $transportSnapshots ?? app(TransportSnapshotService::class);
    }

    /**
     * @return list<string>
     */
    public function generateForTransaction(TransportTransaction $transaction): array
    {
        $failures = [];

        foreach (self::DOCUMENT_TYPES as $documentType) {
            try {
                $this->generate($transaction, $documentType);
            } catch (PdfGenerationException|QrCodeValidationException|FilesystemException|JsonException|RuntimeException $exception) {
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
        } catch (PdfGenerationException|QrCodeValidationException|FilesystemException|JsonException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return false;
        }
    }

    public function exists(TransportTransaction $transaction, string $documentType): bool
    {
        $this->assertDocumentType($documentType);

        try {
            $disk = Storage::disk('transport_documents');
            $metadataPath = $this->metadataPath($transaction, $documentType);

            if (! $disk->exists($this->path($transaction, $documentType)) || ! $disk->exists($metadataPath)) {
                return false;
            }

            $pdf = $disk->get($this->path($transaction, $documentType));
            $metadata = json_decode($disk->get($metadataPath), true, flags: JSON_THROW_ON_ERROR);
            $snapshot = $this->freshSnapshot($transaction);
            $documentSnapshot = $this->transportSnapshots->resolve($snapshot);
            $storedFingerprint = is_array($metadata) ? ($metadata['fingerprint'] ?? null) : null;
            $fingerprintMatches = is_array($metadata)
                && is_string($storedFingerprint)
                && (hash_equals($this->fingerprint($snapshot, $documentType, $documentSnapshot), $storedFingerprint)
                    || hash_equals($this->legacyFingerprint($snapshot, $documentType), $storedFingerprint));

            return is_array($metadata)
                && ($metadata['schema_version'] ?? null) === 1
                && ($metadata['transaction_id'] ?? null) === (string) $transaction->getKey()
                && ($metadata['document_type'] ?? null) === $documentType
                && ($metadata['qr_token'] ?? null) === $snapshot->qr_token
                && $fingerprintMatches
                && is_string($metadata['pdf_sha256'] ?? null)
                && hash_equals(hash('sha256', $pdf), $metadata['pdf_sha256']);
        } catch (FilesystemException|JsonException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return false;
        }
    }

    public function generatedAt(TransportTransaction $transaction, string $documentType): ?Carbon
    {
        $this->assertDocumentType($documentType);

        if (! $this->exists($transaction, $documentType)) {
            return null;
        }

        try {
            $metadata = json_decode(
                Storage::disk('transport_documents')->get($this->metadataPath($transaction, $documentType)),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (FilesystemException|JsonException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return null;
        }

        $generatedAt = is_array($metadata) ? ($metadata['generated_at'] ?? null) : null;

        return is_string($generatedAt) ? Carbon::parse($generatedAt) : null;
    }

    public function contents(TransportTransaction $transaction, string $documentType): string
    {
        $this->assertDocumentType($documentType);

        if (! $this->exists($transaction, $documentType)
            || ! $this->hasCurrentPresentationVersion($transaction, $documentType)) {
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

    private function hasCurrentPresentationVersion(TransportTransaction $transaction, string $documentType): bool
    {
        try {
            $metadata = json_decode(
                Storage::disk('transport_documents')->get($this->metadataPath($transaction, $documentType)),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (FilesystemException|JsonException|RuntimeException $exception) {
            $this->logFailure($transaction, $documentType, $exception);

            return false;
        }

        return is_array($metadata)
            && ($metadata['presentation_version'] ?? null) === self::PRESENTATION_VERSION;
    }

    private function generate(TransportTransaction $transaction, string $documentType): void
    {
        $this->assertDocumentType($documentType);
        $snapshot = $this->freshSnapshot($transaction);
        $documentSnapshot = $this->transportSnapshots->resolve($snapshot);
        $fingerprint = $this->fingerprint($snapshot, $documentType, $documentSnapshot);
        $pdf = $this->qrCodeService->documentPdf($snapshot, $documentType, $documentSnapshot);

        $latestSnapshot = $this->freshSnapshot($transaction);

        if (! hash_equals(
            $fingerprint,
            $this->fingerprint($latestSnapshot, $documentType, $this->transportSnapshots->resolve($latestSnapshot)),
        )) {
            throw new RuntimeException('Transport data changed while the generated document was being created.');
        }

        $disk = Storage::disk('transport_documents');
        $stored = $disk->put(
            $this->path($transaction, $documentType),
            $pdf,
        );

        if (! $stored) {
            throw new RuntimeException('Generated transport document could not be stored.');
        }

        $metadata = json_encode([
            'schema_version' => 1,
            'presentation_version' => self::PRESENTATION_VERSION,
            'transaction_id' => (string) $transaction->getKey(),
            'document_type' => $documentType,
            'qr_token' => $snapshot->qr_token,
            'fingerprint' => $fingerprint,
            'pdf_sha256' => hash('sha256', $pdf),
            'generated_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        if (! $disk->put($this->metadataPath($transaction, $documentType), $metadata)) {
            throw new RuntimeException('Generated transport document metadata could not be stored.');
        }
    }

    private function freshSnapshot(TransportTransaction $transaction): TransportTransaction
    {
        $snapshot = $transaction->fresh(self::DOCUMENT_RELATIONS);

        if (! $snapshot instanceof TransportTransaction) {
            throw new RuntimeException('Transport transaction is no longer available.');
        }

        return $snapshot;
    }

    private function fingerprint(TransportTransaction $transaction, string $documentType, array $snapshot): string
    {
        $documentData = [
            'document_type' => $documentType,
            'transaction_number' => $transaction->transaction_number,
            'iml_number' => $transaction->iml_number,
            'scheduled_at' => $transaction->scheduled_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'vendor' => $snapshot['vendor'],
            'vehicle' => $snapshot['vehicle'],
            'driver' => $snapshot['driver'],
            'waste_type' => $snapshot['waste_type'],
            'origin' => $snapshot['origin'],
            'destination' => $snapshot['destination'],
            'warehouse' => $snapshot['warehouse'],
            'qr_token' => $transaction->qr_token,
        ];

        if ($documentType === 'surat-jalan') {
            $documentData['qr_policy_version'] = 2;
        }

        return hash('sha256', json_encode(
            $documentData,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    private function legacyFingerprint(TransportTransaction $transaction, string $documentType): string
    {
        $transaction->loadMissing(self::DOCUMENT_RELATIONS);

        $documentData = [
            'document_type' => $documentType,
            'transaction_number' => $transaction->transaction_number,
            'iml_number' => $transaction->iml_number,
            'scheduled_at' => $transaction->scheduled_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'vendor_name' => $transaction->vendor?->name,
            'vehicle_plate_number' => $transaction->vehicle?->plate_number,
            'vehicle_type' => $transaction->vehicle?->vehicle_type,
            'waste_type_name' => $transaction->wasteType?->name,
            'waste_type_category' => $transaction->wasteType?->category,
            'origin_name' => $transaction->origin?->name,
            'origin_address' => $transaction->origin?->address,
            'destination_name' => $transaction->destination?->name,
            'destination_address' => $transaction->destination?->address,
            'qr_token' => $transaction->qr_token,
        ];

        if ($documentType === 'surat-jalan') {
            $documentData['qr_policy_version'] = 2;
        }

        return hash('sha256', json_encode(
            $documentData,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    private function path(TransportTransaction $transaction, string $documentType): string
    {
        return 'generated/'.$transaction->getKey().'/'.$documentType.'.pdf';
    }

    private function metadataPath(TransportTransaction $transaction, string $documentType): string
    {
        return 'generated/'.$transaction->getKey().'/'.$documentType.'.metadata.json';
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
