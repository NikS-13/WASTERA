<?php

namespace App\Http\Controllers\Operational;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\TransportWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QrScanController extends Controller
{
    public function index(): View
    {
        return view('workspace.qr-scan');
    }

    public function resolve(Request $request, AuditTrail $auditTrail): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:160'],
        ]);
        [$transaction, $scanMethod] = $this->findScannableTransaction(
            trim($data['code']),
            $request,
            $auditTrail,
        );
        $transaction->load(['vendor', 'vehicle', 'wasteType']);
        $scannedAt = now('Asia/Jakarta');
        $scheduleDateMismatch = $transaction->scheduled_at
            ->timezone('Asia/Jakarta')
            ->toDateString() !== $scannedAt->toDateString();

        $auditTrail->record('transport.qr_scanned', $transaction, [
            'scan_method' => $scanMethod,
            'transaction_status' => $transaction->status->value,
            'scanned_at' => $scannedAt->toIso8601String(),
        ], actor: $request->user());

        $user = $request->user();
        $weighingUrl = null;

        if ($user->hasPermission('weighing.record')
            && in_array($transaction->status, [
                TransactionStatus::AwaitingWeighing,
                TransactionStatus::AwaitingGrossWeighing,
            ], true)) {
            if ($transaction->status === TransactionStatus::AwaitingWeighing
                || $this->hasVerifiedTare($transaction)) {
                $weighingUrl = route('weighing.create', $transaction, false);
            }
        }

        return response()->json([
            'data' => [
                'transaction_number' => $transaction->transaction_number,
                'iml_number' => $transaction->iml_number,
                'vendor' => $transaction->vendor->name,
                'vehicle' => $transaction->vehicle->plate_number,
                'vehicle_type' => $transaction->vehicle->vehicle_type,
                'waste_type' => $transaction->wasteType->name,
                'scheduled_at' => $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
                'status' => $transaction->status->label(),
                'stage_message' => $this->stageMessage($transaction),
                'schedule_date_mismatch' => $scheduleDateMismatch,
                'detail_url' => $user->hasPermission('transactions.view')
                    ? route('transactions.show', $transaction, false)
                    : null,
                'weighing_url' => $weighingUrl,
                'arrival_available' => $user->hasPermission('transport.submit')
                    && $transaction->status === TransactionStatus::InTransit,
            ],
            'message' => 'Transaksi pengangkutan berhasil ditemukan.',
        ]);
    }

    public function recordArrival(
        Request $request,
        TransportWorkflow $workflow,
        AuditTrail $auditTrail,
    ): JsonResponse {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:160'],
        ]);
        [$transaction] = $this->findScannableTransaction(
            trim($data['code']),
            $request,
            $auditTrail,
        );

        $arrivedAt = now('Asia/Jakarta');
        $scheduleDateMismatch = $transaction->scheduled_at
            ->timezone('Asia/Jakarta')
            ->toDateString() !== $arrivedAt->toDateString();

        try {
            $workflow->sendToWeighing($transaction, $request->user(), $arrivedAt);
        } catch (ValidationException $exception) {
            $auditTrail->record('transport.qr_arrival_rejected', $transaction, [
                'attempted_at' => $arrivedAt->toIso8601String(),
                'errors' => $exception->errors(),
            ], reason: $exception->getMessage(), actor: $request->user());

            throw $exception;
        }

        $auditTrail->record('transport.qr_arrival_scanned', $transaction->fresh(), [
            'scanned_at' => $arrivedAt->toIso8601String(),
            'scheduled_date_mismatch' => $scheduleDateMismatch,
        ], actor: $request->user());

        return response()->json([
            'message' => 'Kedatangan berhasil dicatat dan transaksi dikirim ke antrean penimbangan.',
            'data' => [
                'status' => TransactionStatus::AwaitingWeighing->label(),
                'schedule_date_mismatch' => $scheduleDateMismatch,
                'weighing_url' => $request->user()->hasPermission('weighing.record')
                    ? route('weighing.create', $transaction->fresh(), false)
                    : null,
            ],
        ]);
    }

    /**
     * @return array{TransportTransaction, 'qr_token'|'iml_number'}
     */
    private function findScannableTransaction(
        string $code,
        Request $request,
        AuditTrail $auditTrail,
    ): array {
        try {
            [$transaction, $scanMethod] = $this->findTransaction($code);
            $this->ensureScannable($transaction);
            $this->ensureUserCanResolve($transaction, $request->user());

            return [$transaction, $scanMethod];
        } catch (ValidationException $exception) {
            $auditTrail->record('transport.qr_scan_rejected', null, [
                'code_sha256' => hash('sha256', $code),
            ], reason: $exception->getMessage(), actor: $request->user());

            throw $exception;
        }
    }

    /**
     * @return array{TransportTransaction, 'qr_token'|'iml_number'}
     */
    private function findTransaction(string $code): array
    {
        $isLegacyQrCode = preg_match('/\AWASTERA:1:([a-f0-9]{64})\z/i', $code, $matches) === 1;
        $isPublicVerificationUrl = ! $isLegacyQrCode
            && preg_match(
                '~\Ahttps://wastera\.web\.id/verifikasi/dokumen/([a-f0-9]{64})/(?:iml|surat-jalan)/?\z~i',
                $code,
                $matches,
            ) === 1;

        if ($isLegacyQrCode || $isPublicVerificationUrl) {
            $transaction = TransportTransaction::query()
                ->with(['vendor', 'vehicle', 'wasteType'])
                ->where('qr_token', strtolower($matches[1]))
                ->first();

            if ($transaction === null) {
                throw ValidationException::withMessages([
                    'code' => 'QR Code tidak dikenal. Periksa kembali QR atau masukkan nomor IML.',
                ]);
            }

            return [$transaction, 'qr_token'];
        }

        $matches = TransportTransaction::query()
            ->with(['vendor', 'vehicle', 'wasteType'])
            ->where('iml_number', $code)
            ->limit(2)
            ->get();

        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'code' => $matches->isEmpty()
                    ? 'QR Code atau nomor IML tidak ditemukan.'
                    : 'Nomor IML digunakan oleh lebih dari satu transaksi. Gunakan QR Code untuk memilih transaksi dengan tepat.',
            ]);
        }

        $transaction = $matches->first();

        if (! $transaction instanceof TransportTransaction) {
            throw ValidationException::withMessages([
                'code' => 'QR Code atau nomor IML tidak ditemukan.',
            ]);
        }

        return [$transaction, 'iml_number'];
    }

    private function ensureScannable(TransportTransaction $transaction): void
    {
        if (in_array($transaction->status, [
            TransactionStatus::Cancelled,
            TransactionStatus::Rejected,
        ], true)) {
            throw ValidationException::withMessages([
                'code' => 'Transaksi ini dibatalkan atau ditolak sehingga tidak dapat diproses.',
            ]);
        }

        if ($transaction->status === TransactionStatus::AwaitingGrossWeighing
            && ! $this->hasVerifiedTare($transaction)) {
            throw ValidationException::withMessages([
                'code' => 'Penimbangan Bruto belum dapat dilakukan sebelum hasil Tara diverifikasi Petugas Timbang.',
            ]);
        }
    }

    private function ensureUserCanResolve(TransportTransaction $transaction, ?User $user): void
    {
        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'code' => 'Anda harus masuk untuk memindai transaksi operasional.',
            ]);
        }

        if ($user->hasPermission('transactions.view')) {
            return;
        }

        $canAccessWeighingStage = $user->hasPermission('weighing.access')
            && ($transaction->status === TransactionStatus::AwaitingWeighing
                || ($transaction->status === TransactionStatus::AwaitingGrossWeighing
                    && $this->hasVerifiedTare($transaction)));
        $canAccessArrivalStage = $user->hasPermission('transport.submit')
            && $transaction->status === TransactionStatus::InTransit;

        if ($canAccessWeighingStage || $canAccessArrivalStage) {
            return;
        }

        $message = $user->hasPermission('weighing.access')
            ? match ($transaction->status) {
                TransactionStatus::AwaitingTareVerification => 'Tara telah dicatat dan menunggu verifikasi Petugas Timbang.',
                TransactionStatus::AwaitingLoading => 'Timbang Tara sudah dicatat. Selesaikan pemuatan sebelum tahap timbang Bruto.',
                TransactionStatus::AwaitingGrossWeighing => 'Penimbangan Bruto belum dapat dilakukan sebelum hasil Tara diverifikasi Petugas Timbang.',
                default => 'QR ini tidak berada pada tahap timbang Tara atau Bruto yang dapat diakses.',
            }
        : ($user->hasPermission('transport.submit')
            ? 'Pemindaian kedatangan hanya tersedia ketika transaksi berstatus Dalam perjalanan.'
            : 'Transaksi tidak berada pada tahap operasional yang dapat diakses oleh hak akses Anda.');

        throw ValidationException::withMessages(['code' => $message]);
    }

    private function stageMessage(TransportTransaction $transaction): string
    {
        return match ($transaction->status) {
            TransactionStatus::Scheduled => 'Jadwal masih terencana. Tandai kendaraan dalam perjalanan dan catat kedatangan sebelum penimbangan Tara.',
            TransactionStatus::InTransit => 'Catat kedatangan kendaraan terlebih dahulu untuk memulai penimbangan Tara.',
            TransactionStatus::AwaitingWeighing => 'Tahap berikutnya adalah penimbangan Tara. Petugas mencatat berat; waktu dicatat otomatis oleh server dan Dokumen Timbang 1 dibuat terpisah.',
            TransactionStatus::AwaitingTareVerification => 'Tara telah dicatat dan menunggu verifikasi Petugas Timbang.',
            TransactionStatus::AwaitingLoading => $this->hasVerifiedTare($transaction)
                ? 'Tara telah diverifikasi. Selesaikan pemuatan sebelum membuka tahap penimbangan Bruto.'
                : 'Tara telah dicatat dan menunggu verifikasi Petugas Timbang.',
            TransactionStatus::AwaitingGrossWeighing => $transaction->currentWeighing()->exists()
                && $this->hasVerifiedTare($transaction)
                ? 'Tahap berikutnya adalah penimbangan Bruto. Petugas mencatat berat; waktu dicatat otomatis oleh server dan Dokumen Timbang 2 dibuat terpisah.'
                : 'Penimbangan Bruto belum dapat dibuka sebelum hasil Tara diverifikasi Petugas Timbang.',
            TransactionStatus::AwaitingGrossVerification => 'Bruto telah dicatat dan menunggu verifikasi Petugas Timbang.',
            TransactionStatus::Completed,
            TransactionStatus::Approved => 'Tahap penimbangan telah selesai; transaksi tidak dapat ditimbang kembali pada tahap ini.',
            TransactionStatus::AwaitingApproval,
            TransactionStatus::ReverificationRequired => 'Hasil timbang menunggu persetujuan Supervisor.',
            TransactionStatus::SupervisorRejected => 'Supervisor mengembalikan hasil timbang kepada Petugas Timbang untuk diperbaiki.',
            TransactionStatus::RevisionRequired => 'Transaksi memerlukan revisi sebelum proses operasional berikutnya.',
            TransactionStatus::Rejected,
            TransactionStatus::Cancelled => 'Transaksi ditolak atau dibatalkan dan tidak dapat diproses.',
            TransactionStatus::AwaitingAdministration => 'Penimbangan telah selesai. Lengkapi administrasi transaksi.',
        };
    }

    private function hasVerifiedTare(TransportTransaction $transaction): bool
    {
        return $transaction->currentWeighing()
            ->whereNotNull('tare_weight')
            ->whereNotNull('tare_weighed_at')
            ->whereNotNull('tare_verified_at')
            ->exists();
    }
}
