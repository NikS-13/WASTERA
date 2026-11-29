<?php

namespace App\Notifications;

use App\Models\MasterDataProposal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MasterDataProposalSubmitted extends Notification
{
    use Queueable;

    public function __construct(public MasterDataProposal $proposal) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, int|string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'proposal_id' => $this->proposal->getKey(),
            'category' => $this->proposal->category,
            'type' => $this->proposal->type,
            'submitted_by' => $this->proposal->submitted_by,
            'message' => 'Pengajuan data referensi baru menunggu pemeriksaan.',
        ];
    }
}
