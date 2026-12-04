<?php

namespace App\Http\Controllers\Operational;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\VendorInvoice;
use App\Services\OperationalTonnageSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperationalDashboardController extends Controller
{
    public function __invoke(Request $request, OperationalTonnageSummary $tonnageSummary): View
    {
        $user = $request->user();
        $canViewTransactions = $user->hasPermission('transactions.view');
        $canManageTransactions = $user->hasPermission('transactions.manage');
        $canViewDocuments = $user->hasPermission('documents.manage')
            || $user->hasPermission('documents.verify');
        $canManageInvoices = $user->hasPermission('invoices.manage');
        $canViewInvoiceReports = $user->hasPermission('invoices.reports');
        $canViewReports = $user->hasPermission('reports.view');
        $openStatuses = [
            TransactionStatus::Scheduled->value,
            TransactionStatus::InTransit->value,
            TransactionStatus::AwaitingWeighing->value,
            TransactionStatus::AwaitingTareVerification->value,
            TransactionStatus::AwaitingLoading->value,
            TransactionStatus::AwaitingGrossWeighing->value,
            TransactionStatus::AwaitingGrossVerification->value,
            TransactionStatus::AwaitingAdministration->value,
            TransactionStatus::AwaitingApproval->value,
            TransactionStatus::SupervisorRejected->value,
            TransactionStatus::ReverificationRequired->value,
            TransactionStatus::RevisionRequired->value,
        ];

        $metrics = [];

        if ($canViewTransactions) {
            $metrics += [
                'scheduled' => TransportTransaction::where('status', TransactionStatus::Scheduled->value)->count(),
                'active' => TransportTransaction::whereIn('status', $openStatuses)->count(),
                'late' => TransportTransaction::whereIn('status', [
                    TransactionStatus::Scheduled->value,
                    TransactionStatus::InTransit->value,
                ])->where('scheduled_at', '<', now())->count(),
                'awaitingApproval' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingApproval->value,
                    TransactionStatus::ReverificationRequired->value,
                ])->count(),
            ];
        }

        if ($canViewDocuments) {
            $metrics['incompleteDocuments'] = TransportTransaction::whereIn('status', $openStatuses)
                ->where(function (Builder $query): void {
                    $query->whereDoesntHave('latestDocuments')
                        ->orWhereHas('latestDocuments', fn (Builder $documents) => $documents->whereIn('verification_status', ['pending', 'needs_revision']));
                })->count();
        }

        if ($canManageInvoices || $canViewInvoiceReports) {
            $metrics['unrecordedInvoices'] = VendorInvoice::query()
                ->where('status', '!=', 'cancelled')
                ->where('status', '!=', 'paid')
                ->where(function (Builder $query): void {
                    $query->whereNull('total_amount')
                        ->orWhereRaw("total_amount > (SELECT COALESCE(SUM(amount), 0) FROM vendor_invoice_payments WHERE vendor_invoice_payments.vendor_invoice_id = vendor_invoices.id AND status = 'paid')");
                })
                ->count();
            $metrics['dueDateInvoices'] = VendorInvoice::query()
                ->where('status', '!=', 'cancelled')
                ->where('status', '!=', 'paid')
                ->whereNotNull('due_date')
                ->where(function (Builder $query): void {
                    $query->whereNull('total_amount')
                        ->orWhereRaw("total_amount > (SELECT COALESCE(SUM(amount), 0) FROM vendor_invoice_payments WHERE vendor_invoice_payments.vendor_invoice_id = vendor_invoices.id AND status = 'paid')");
                })
                ->count();
        }

        return view('petugas_operasional.dashboard', [
            'canViewTransactions' => $canViewTransactions,
            'canManageTransactions' => $canManageTransactions,
            'canViewDocuments' => $canViewDocuments,
            'canViewReports' => $canViewReports,
            'hasInvoiceAccess' => $canManageInvoices || $canViewInvoiceReports,
            'metrics' => $metrics,
            'transactions' => $canViewTransactions ? TransportTransaction::with(['vendor', 'wasteType'])
                ->whereIn('status', $openStatuses)
                ->orderBy('scheduled_at')
                ->limit(8)
                ->get() : collect(),
            'tonnageByCategory' => $canViewReports ? $tonnageSummary->byWasteCategory() : [],
        ]);
    }
}
