<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Scheduled = 'scheduled';
    case InTransit = 'in_transit';
    case AwaitingWeighing = 'awaiting_weighing';
    case AwaitingTareVerification = 'awaiting_tare_verification';
    case AwaitingLoading = 'awaiting_loading';
    case AwaitingGrossWeighing = 'awaiting_gross_weighing';
    case AwaitingGrossVerification = 'awaiting_gross_verification';
    case AwaitingAdministration = 'awaiting_administration';
    case Completed = 'completed';
    case AwaitingApproval = 'awaiting_approval';
    case RevisionRequired = 'revision_required';
    case SupervisorRejected = 'supervisor_rejected';
    case ReverificationRequired = 'reverification_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Terjadwal',
            self::InTransit => 'Dalam perjalanan',
            self::AwaitingWeighing => 'Menunggu penimbangan',
            self::AwaitingTareVerification => 'Menunggu verifikasi Tara',
            self::AwaitingLoading => 'Menunggu pemuatan',
            self::AwaitingGrossWeighing => 'Menunggu timbang bruto',
            self::AwaitingGrossVerification => 'Menunggu verifikasi Bruto',
            self::AwaitingAdministration => 'Menunggu kelengkapan administrasi',
            self::Completed => 'Selesai',
            self::AwaitingApproval => 'Menunggu persetujuan',
            self::RevisionRequired => 'Memerlukan revisi',
            self::SupervisorRejected => 'Ditolak Supervisor',
            self::ReverificationRequired => 'Perlu verifikasi ulang',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
