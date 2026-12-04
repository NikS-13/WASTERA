<?php

namespace App\Http\Controllers\Supervisor;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\WeighingCorrectionRequest;
use App\Services\OperationalTonnageSummary;
use Illuminate\View\View;

class SupervisorDashboardController extends Controller
{
    public function __invoke(OperationalTonnageSummary $tonnageSummary): View
    {
        $user = auth()->user();
        $canAccessApprovals = $user->hasPermission('approvals.access');
        $canVerifyDocuments = $user->hasPermission('documents.verify');
        $canViewReports = $user->hasPermission('reports.view');
        $metrics = [];

        if ($canAccessApprovals) {
            $metrics += [
                'awaitingApproval' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingApproval->value,
                    TransactionStatus::ReverificationRequired->value,
                ])->count(),
                'nonZeroDifferences' => Approval::whereIn('id', Approval::query()
                    ->selectRaw('MAX(id)')
                    ->where('decision', 'approved')
                    ->groupBy('transport_transaction_id'))
                    ->whereNotNull('tonnage_difference')
                    ->where('tonnage_difference', '<>', 0)
                    ->count(),
                'revisionRequired' => TransportTransaction::where('status', TransactionStatus::RevisionRequired->value)->count(),
                'pendingCorrections' => WeighingCorrectionRequest::where('status', 'pending')->count(),
            ];
        }

        if ($canVerifyDocuments) {
            $metrics['pendingDocuments'] = TransportDocument::latestVersion()
                ->whereIn('verification_status', ['pending', 'needs_revision'])
                ->count();
        }

        return view('supervisor.dashboard', [
            'canAccessApprovals' => $canAccessApprovals,
            'canVerifyDocuments' => $canVerifyDocuments,
            'canViewReports' => $canViewReports,
            'metrics' => $metrics,
            'recentApprovals' => $canAccessApprovals ? Approval::with(['transaction.vendor', 'approver'])
                ->latest()
                ->limit(8)
                ->get() : collect(),
            'tonnageByCategory' => $canViewReports ? $tonnageSummary->byWasteCategory() : [],
        ]);
    }
}
