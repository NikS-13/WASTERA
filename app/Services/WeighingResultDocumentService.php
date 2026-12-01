<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\TransactionStatus;
use App\Models\TransportTransaction;
use App\Models\WeighingRecord;
use Barryvdh\DomPDF\Facade\Pdf;

class WeighingResultDocumentService
{
    public function render(TransportTransaction $transaction, WeighingRecord $record): string
    {
        $transaction->loadMissing(['vendor', 'vehicle', 'wasteType', 'origin', 'destination']);
        $record->loadMissing(['tareWeigher', 'grossWeigher', 'weigher']);
        $approval = $transaction->approvals()
            ->with('approver')
            ->where('weighing_record_id', $record->id)
            ->latest('id')
            ->first();

        $verificationStatus = match ($approval?->decision) {
            ApprovalDecision::Approved => 'Disetujui Supervisor',
            ApprovalDecision::Rejected => 'Ditolak Supervisor',
            ApprovalDecision::RevisionRequired => 'Memerlukan revisi Supervisor',
            default => $transaction->status === TransactionStatus::AwaitingApproval
                ? 'Menunggu verifikasi Supervisor'
                : 'Belum diverifikasi Supervisor',
        };

        return Pdf::loadView('workspace.documents.weighing-result', [
            'transaction' => $transaction,
            'record' => $record,
            'approval' => $approval,
            'verificationStatus' => $verificationStatus,
        ])->setPaper('a4')->output();
    }
}
