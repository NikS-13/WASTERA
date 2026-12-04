<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Services\AuditTrail;
use App\Services\TransportWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransportDocumentController extends Controller
{
    public function create(TransportTransaction $transaction): View
    {
        $this->ensureDocumentManagementAllowed($transaction);

        return view('petugas_operasional.documents.form', [
            'transaction' => $transaction,
            'document' => null,
        ]);
    }

    public function replaceForm(TransportTransaction $transaction, TransportDocument $document): View
    {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);
        $this->ensureDocumentManagementAllowed($transaction);
        abort_unless(TransportDocument::latestVersion()->whereKey($document->getKey())->exists(), 404);

        return view('petugas_operasional.documents.form', [
            'transaction' => $transaction,
            'document' => $document,
        ]);
    }

    public function store(
        Request $request,
        TransportTransaction $transaction,
        AuditTrail $auditTrail,
        TransportWorkflow $workflow,
    ): RedirectResponse|JsonResponse {
        $this->ensureDocumentManagementAllowed($transaction);

        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:100'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $file = $data['document'];
        $path = $file->store((string) $transaction->id, 'transport_documents');

        if ($path === false) {
            throw ValidationException::withMessages([
                'document' => 'Berkas tidak berhasil disimpan. Silakan coba kembali.',
            ]);
        }

        try {
            $document = DB::transaction(function () use ($transaction, $data, $file, $path, $request, $auditTrail, $workflow): TransportDocument {
                $locked = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

                if (in_array($locked->status->value, ['approved', 'rejected', 'cancelled'], true)) {
                    throw ValidationException::withMessages([
                        'document' => 'Dokumen tidak dapat ditambahkan pada transaksi yang sudah final.',
                    ]);
                }

                $document = $locked->documents()->create([
                    'document_type' => trim($data['document_type']),
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'storage_path' => $path,
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                    'verification_status' => 'pending',
                ]);

                $auditTrail->record('document.uploaded', $document, [
                    'transaction_number' => $locked->transaction_number,
                    'document_type' => $document->document_type,
                    'original_name' => $document->original_name,
                    'file_size' => $document->file_size,
                ]);

                $workflow->refreshCompletion($locked, $request->user());

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($path);

            throw $exception;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['document' => $this->documentData($document)],
                'message' => 'Dokumen berhasil diunggah.',
            ], 201);
        }

        return redirect()->route('transactions.show', $transaction)->with('status', 'Dokumen berhasil diunggah. Pemeriksaan Supervisor bukan syarat penyelesaian transaksi.');
    }

    public function replace(
        Request $request,
        TransportTransaction $transaction,
        TransportDocument $document,
        AuditTrail $auditTrail,
        TransportWorkflow $workflow,
    ): RedirectResponse|JsonResponse {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);
        $this->ensureDocumentManagementAllowed($transaction);

        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $file = $data['document'];
        $path = $file->store((string) $transaction->id, 'transport_documents');

        if ($path === false) {
            throw ValidationException::withMessages([
                'document' => 'Berkas tidak berhasil disimpan. Silakan coba kembali.',
            ]);
        }

        try {
            $replacement = DB::transaction(function () use ($transaction, $document, $file, $path, $request, $auditTrail, $workflow): TransportDocument {
                $lockedTransaction = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
                $lockedDocument = TransportDocument::whereKey($document->getKey())->lockForUpdate()->firstOrFail();

                $this->ensureDocumentManagementAllowed($lockedTransaction);

                if ($lockedDocument->transport_transaction_id !== $lockedTransaction->id
                    || ! TransportDocument::latestVersion()->whereKey($lockedDocument->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'document' => 'Hanya versi dokumen aktif terbaru yang dapat diganti.',
                    ]);
                }

                $replacement = $lockedTransaction->documents()->create([
                    'document_type' => $lockedDocument->document_type,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'storage_path' => $path,
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                    'verification_status' => 'pending',
                ]);

                $auditTrail->record('document.replaced', $replacement, [
                    'transaction_number' => $lockedTransaction->transaction_number,
                    'document_type' => $replacement->document_type,
                    'previous_document_id' => $lockedDocument->id,
                    'original_name' => $replacement->original_name,
                    'file_size' => $replacement->file_size,
                ], actor: $request->user());

                $workflow->refreshCompletion($lockedTransaction, $request->user());

                return $replacement;
            });
        } catch (\Throwable $exception) {
            Storage::disk('transport_documents')->delete($path);

            throw $exception;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['document' => $this->documentData($replacement)],
                'message' => 'Dokumen diganti sebagai versi baru.',
            ], 201);
        }

        return redirect()->route('transactions.show', $transaction)->with('status', 'Dokumen diganti sebagai versi baru. Berkas lama tetap tersimpan dalam riwayat.');
    }

    public function archive(
        Request $request,
        TransportTransaction $transaction,
        TransportDocument $document,
        AuditTrail $auditTrail,
    ): RedirectResponse|JsonResponse {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);
        $this->ensureDocumentManagementAllowed($transaction);

        DB::transaction(function () use ($request, $transaction, $document, $auditTrail): void {
            $lockedTransaction = TransportTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedDocument = TransportDocument::whereKey($document->getKey())->lockForUpdate()->firstOrFail();

            $this->ensureDocumentManagementAllowed($lockedTransaction);

            if ($lockedDocument->archived_at !== null) {
                throw ValidationException::withMessages([
                    'document' => 'Dokumen ini sudah diarsipkan.',
                ]);
            }

            $isLatestWaybill = mb_strtolower(trim($lockedDocument->document_type)) === 'surat jalan'
                && TransportDocument::latestVersion()->whereKey($lockedDocument->getKey())->exists();

            if (in_array($lockedTransaction->status->value, [
                'completed',
                'awaiting_approval',
                'reverification_required',
            ], true)
                && $isLatestWaybill
                && ! $lockedTransaction->documents()
                    ->where('id', '!=', $lockedDocument->getKey())
                    ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
                    ->whereNull('archived_at')
                    ->exists()) {
                throw ValidationException::withMessages([
                    'document' => 'Surat Jalan aktif terakhir pada transaksi selesai tidak dapat diarsipkan. Unggah versi pengganti terlebih dahulu.',
                ]);
            }

            $lockedDocument->update([
                'archived_at' => now(),
                'archived_by' => $request->user()->id,
            ]);

            $auditTrail->record('document.archived', $lockedDocument, [
                'transaction_number' => $lockedTransaction->transaction_number,
                'document_type' => $lockedDocument->document_type,
                'original_name' => $lockedDocument->original_name,
                'storage_path' => $lockedDocument->storage_path,
            ], actor: $request->user());
        });

        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['document' => $this->documentData($document->refresh())],
                'message' => 'Dokumen diarsipkan. Berkas dan riwayatnya tetap tersimpan.',
            ]);
        }

        return back()->with('status', 'Dokumen diarsipkan. Berkas dan riwayatnya tetap tersimpan.');
    }

    public function download(TransportTransaction $transaction, TransportDocument $document): StreamedResponse
    {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);
        abort_unless(Storage::disk('transport_documents')->exists($document->storage_path), 404, 'Berkas dokumen tidak ditemukan.');

        return Storage::disk('transport_documents')->download(
            $document->storage_path,
            $this->safeFilename($document->original_name),
            ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function preview(TransportTransaction $transaction, TransportDocument $document): StreamedResponse
    {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);
        abort_unless(Storage::disk('transport_documents')->exists($document->storage_path), 404, 'Berkas dokumen tidak ditemukan.');

        $stream = Storage::disk('transport_documents')->readStream($document->storage_path);
        abort_if($stream === false, 404, 'Berkas dokumen tidak dapat dibaca.');
        $filename = $this->safeFilename($document->original_name);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(
        Request $request,
        TransportTransaction $transaction,
        TransportDocument $document,
        TransportWorkflow $workflow,
    ): RedirectResponse|JsonResponse {
        abort_unless($document->transport_transaction_id === $transaction->id, 404);

        $data = $request->validate([
            'decision' => ['required', 'in:verified,needs_revision'],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,needs_revision'],
        ]);

        $workflow->verifyDocument(
            $document,
            $data['decision'] === 'verified',
            $data['note'] ?? null,
            $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['document' => $this->documentData($document->refresh())],
                'message' => 'Hasil pemeriksaan dokumen berhasil dicatat.',
            ]);
        }

        return back()->with('status', 'Hasil pemeriksaan dokumen berhasil dicatat.');
    }

    private function ensureDocumentManagementAllowed(TransportTransaction $transaction): void
    {
        abort_if(in_array($transaction->status->value, ['approved', 'rejected', 'cancelled'], true), 403);
    }

    private function safeFilename(string $filename): string
    {
        $name = Str::slug(Str::ascii(pathinfo($filename, PATHINFO_FILENAME))) ?: 'dokumen';
        $extension = Str::lower(Str::ascii(pathinfo($filename, PATHINFO_EXTENSION)));

        return $name.($extension !== '' ? '.'.$extension : '');
    }

    /**
     * @return array<string, mixed>
     */
    private function documentData(TransportDocument $document): array
    {
        return [
            'id' => $document->getKey(),
            'document_type' => $document->document_type,
            'original_filename' => $document->original_name,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'verification_status' => $document->verification_status,
            'verification_note' => $document->verification_note,
            'verified_at' => $document->verified_at?->toISOString(),
            'archived_at' => $document->archived_at?->toISOString(),
        ];
    }
}
