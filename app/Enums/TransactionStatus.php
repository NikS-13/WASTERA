<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Scheduled = 'scheduled';
    case InTransit = 'in_transit';
    case AwaitingWeighing = 'awaiting_weighing';
    case AwaitingLoading = 'awaiting_loading';
    case AwaitingGrossWeighing = 'awaiting_gross_weighing';
    case AwaitingAdministration = 'awaiting_administration';
    case Completed = 'completed';
    case AwaitingApproval = 'awaiting_approval';
    case RevisionRequired = 'revision_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Terjadwal',
            self::InTransit => 'Dalam perjalanan',
            self::AwaitingWeighing => 'Menunggu penimbangan',
            self::AwaitingLoading => 'Menunggu pemuatan',
            self::AwaitingGrossWeighing => 'Menunggu timbang bruto',
            self::AwaitingAdministration => 'Menunggu kelengkapan administrasi',
            self::Completed => 'Selesai',
            self::AwaitingApproval => 'Menunggu persetujuan',
            self::RevisionRequired => 'Memerlukan revisi',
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
