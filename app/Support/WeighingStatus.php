<?php

namespace App\Support;

use App\Enums\TransactionStatus;
use App\Models\TransportTransaction;

class WeighingStatus
{
    public static function key(TransportTransaction $transaction): string
    {
        $record = $transaction->currentWeighing;

        return match ($transaction->status) {
            TransactionStatus::AwaitingWeighing => 'waiting_tare',
            TransactionStatus::AwaitingTareVerification => 'waiting_tare_verification',
            TransactionStatus::AwaitingLoading => $record?->tare_verified_at !== null
                ? 'tare_verified'
                : 'waiting_tare_verification',
            TransactionStatus::AwaitingGrossWeighing => 'waiting_gross',
            TransactionStatus::AwaitingGrossVerification => 'waiting_gross_verification',
            TransactionStatus::AwaitingApproval,
            TransactionStatus::ReverificationRequired => 'waiting_supervisor',
            TransactionStatus::Approved => 'approved',
            TransactionStatus::SupervisorRejected,
            TransactionStatus::RevisionRequired,
            TransactionStatus::Rejected => 'needs_correction',
            default => 'not_started',
        };
    }

    public static function label(TransportTransaction $transaction): string
    {
        return match (self::key($transaction)) {
            'waiting_tare' => 'Menunggu Tara',
            'waiting_tare_verification' => 'Menunggu Verifikasi Tara',
            'tare_verified' => 'Tara Terverifikasi',
            'waiting_gross' => 'Menunggu Bruto',
            'waiting_gross_verification' => 'Menunggu Verifikasi Bruto',
            'waiting_supervisor' => 'Menunggu Persetujuan Supervisor',
            'approved' => 'Disetujui',
            'needs_correction' => 'Ditolak atau Perlu Perbaikan',
            default => 'Belum Memulai Penimbangan',
        };
    }

    public static function nextAction(TransportTransaction $transaction): string
    {
        return match (self::key($transaction)) {
            'waiting_tare' => 'Pindai QR transaksi, lalu catat Tara.',
            'waiting_tare_verification' => 'Periksa dan verifikasi Tara sebelum membuka tahap Bruto.',
            'tare_verified' => 'Tara sudah terverifikasi. Pindai QR kembali untuk melanjutkan pencatatan Bruto setelah pemuatan selesai.',
            'waiting_gross' => 'Pindai QR transaksi, lalu catat Bruto.',
            'waiting_gross_verification' => 'Periksa kembali Tara, Bruto, dan Netto; kemudian verifikasi Bruto.',
            'waiting_supervisor' => 'Hasil menunggu pemeriksaan dan persetujuan akhir Supervisor.',
            'approved' => 'Penimbangan telah disetujui Supervisor.',
            'needs_correction' => 'Perbaiki hasil sesuai alasan penolakan atau revisi, lalu verifikasi kembali.',
            default => 'Lakukan QR atau selesaikan tahap operasional sebelum penimbangan.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function filters(): array
    {
        return [
            '' => 'Semua Status',
            'waiting_tare' => 'Menunggu Tara',
            'waiting_tare_verification' => 'Menunggu Verifikasi Tara',
            'tare_verified' => 'Tara Terverifikasi',
            'waiting_gross' => 'Menunggu Bruto',
            'waiting_gross_verification' => 'Menunggu Verifikasi Bruto',
            'waiting_supervisor' => 'Menunggu Persetujuan Supervisor',
            'approved' => 'Disetujui',
            'needs_correction' => 'Ditolak atau Perlu Perbaikan',
        ];
    }
}
