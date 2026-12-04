<?php

namespace App\Http\Controllers\Internal;

use App\Enums\TransactionStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\WeighingCorrectionRequest;
use App\Models\WeighingRecord;
use App\Services\OperationalTonnageSummary;
use App\Support\WeighingStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WorkspaceDashboardController extends Controller
{
    public function __invoke(Request $request, OperationalTonnageSummary $tonnageSummary): View
    {
        /** @var User $user */
        $user = $request->user();
        $canViewTransactions = $user->hasPermission('transactions.view');
        $canCreateTransactions = $user->hasPermission('transport.create');
        $canManageDocuments = $user->hasPermission('documents.manage');
        $canVerifyDocuments = $user->hasPermission('documents.verify');
        $canAccessWeighing = $user->hasPermission('weighing.access');
        $canRecordWeighing = $user->hasPermission('weighing.record');
        $canRequestWeighingCorrection = $user->hasPermission('weighing.correction');
        $canAccessApprovals = $user->hasPermission('approvals.access');
        $canViewReports = $user->hasPermission('reports.view');
        $canExportReports = $user->hasPermission('reports.export');
        $canManageInvoices = $user->hasPermission('invoices.manage');
        $canViewInvoiceReports = $user->hasPermission('invoices.reports');

        $activeStatuses = [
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
        $isWeighingRole = $user->role === Role::Weighing;
        $weighingSearch = trim((string) $request->query('search', ''));
        $weighingStatus = (string) $request->query('status', '');

        $weighingBaseQuery = TransportTransaction::with(['vendor', 'vehicle', 'wasteType', 'currentWeighing'])
            ->whereIn('status', [
                TransactionStatus::AwaitingWeighing,
                TransactionStatus::AwaitingTareVerification,
                TransactionStatus::AwaitingLoading,
                TransactionStatus::AwaitingGrossWeighing,
                TransactionStatus::AwaitingGrossVerification,
                TransactionStatus::AwaitingApproval,
                TransactionStatus::ReverificationRequired,
                TransactionStatus::Approved,
                TransactionStatus::SupervisorRejected,
                TransactionStatus::RevisionRequired,
                TransactionStatus::Rejected,
            ]);

        $weighingList = $isWeighingRole
            ? (clone $weighingBaseQuery)
                ->when($weighingSearch !== '', function (Builder $query) use ($weighingSearch): void {
                    $query->where(function (Builder $searchQuery) use ($weighingSearch): void {
                        $searchQuery->where('iml_number', 'like', '%'.$weighingSearch.'%')
                            ->orWhere('transaction_number', 'like', '%'.$weighingSearch.'%')
                            ->orWhereHas('vendor', fn (Builder $vendorQuery) => $vendorQuery->where('name', 'like', '%'.$weighingSearch.'%'))
                            ->orWhereHas('vehicle', fn (Builder $vehicleQuery) => $vehicleQuery->where('plate_number', 'like', '%'.$weighingSearch.'%'))
                            ->orWhereHas('wasteType', fn (Builder $wasteQuery) => $wasteQuery->where('name', 'like', '%'.$weighingSearch.'%'));
                    });
                })
                ->when($weighingStatus !== '', function (Builder $query) use ($weighingStatus): void {
                    match ($weighingStatus) {
                        'waiting_tare' => $query->where('status', TransactionStatus::AwaitingWeighing),
                        'waiting_tare_verification' => $query->whereIn('status', [TransactionStatus::AwaitingTareVerification, TransactionStatus::AwaitingLoading])
                            ->whereHas('currentWeighing', fn (Builder $recordQuery) => $recordQuery->whereNull('tare_verified_at')),
                        'tare_verified' => $query->where('status', TransactionStatus::AwaitingLoading)
                            ->whereHas('currentWeighing', fn (Builder $recordQuery) => $recordQuery->whereNotNull('tare_verified_at')),
                        'waiting_gross' => $query->where('status', TransactionStatus::AwaitingGrossWeighing),
                        'waiting_gross_verification' => $query->where('status', TransactionStatus::AwaitingGrossVerification),
                        'waiting_supervisor' => $query->whereIn('status', [TransactionStatus::AwaitingApproval, TransactionStatus::ReverificationRequired]),
                        'approved' => $query->where('status', TransactionStatus::Approved),
                        'needs_correction' => $query->whereIn('status', [TransactionStatus::SupervisorRejected, TransactionStatus::RevisionRequired, TransactionStatus::Rejected]),
                        default => null,
                    };
                })
                ->orderBy('scheduled_at')
                ->paginate(10, ['*'], 'weighing_page')
                ->withQueryString()
            : collect();

        $waitingForWeighingQuery = $isWeighingRole
            ? (clone $weighingBaseQuery)->where(function (Builder $query): void {
                $query->whereIn('status', [
                    TransactionStatus::AwaitingWeighing,
                    TransactionStatus::AwaitingTareVerification,
                    TransactionStatus::AwaitingGrossWeighing,
                    TransactionStatus::AwaitingGrossVerification,
                    TransactionStatus::SupervisorRejected,
                    TransactionStatus::RevisionRequired,
                ]);
            })->orderByRaw("CASE status
                WHEN 'supervisor_rejected' THEN 1
                WHEN 'revision_required' THEN 2
                WHEN 'awaiting_tare_verification' THEN 3
                WHEN 'awaiting_gross_verification' THEN 4
                WHEN 'awaiting_weighing' THEN 5
                WHEN 'awaiting_gross_weighing' THEN 6
                ELSE 7 END")
                ->orderBy('scheduled_at')
                ->limit(10)
                ->get()
            : collect();

        if ($canViewTransactions) {
            $metrics[] = [
                'label' => 'Pengangkutan aktif',
                'value' => TransportTransaction::whereIn('status', $activeStatuses)->count(),
                'note' => 'Belum mencapai status final',
            ];
            $metrics[] = [
                'label' => 'Menunggu penimbangan',
                'value' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingWeighing->value,
                    TransactionStatus::AwaitingTareVerification->value,
                    TransactionStatus::AwaitingGrossWeighing->value,
                    TransactionStatus::AwaitingGrossVerification->value,
                ])->count(),
                'note' => 'Antrean Tara dan Bruto',
            ];
            $metrics[] = [
                'label' => 'Kedatangan terlambat',
                'value' => TransportTransaction::where('arrival_delay_minutes', '>', 0)->count(),
                'note' => 'Dihitung dari jadwal dan waktu kedatangan yang dicatat',
            ];
            $metrics[] = [
                'label' => 'Belum tiba setelah jadwal',
                'value' => TransportTransaction::whereNull('arrived_at')
                    ->where('scheduled_at', '<', now())
                    ->whereIn('status', [
                        TransactionStatus::Scheduled->value,
                        TransactionStatus::InTransit->value,
                    ])->count(),
                'note' => 'Jadwal terlewati tanpa catatan kedatangan',
            ];
        }

        if ($canManageDocuments || $canVerifyDocuments) {
            $metrics[] = [
                'label' => 'Dokumen perlu diperiksa',
                'value' => TransportDocument::latestVersion()
                    ->whereIn('verification_status', ['pending', 'needs_revision'])
                    ->count(),
                'note' => 'Hanya versi dokumen terbaru',
            ];
        }

        if ($canAccessWeighing) {
            $metrics[] = [
                'label' => 'Catatan timbang saya',
                'value' => WeighingRecord::where('weighed_by', $user->id)->count(),
                'note' => 'Riwayat input akun ini',
            ];
        }

        if ($canRequestWeighingCorrection) {
            $metrics[] = [
                'label' => 'Permintaan koreksi saya',
                'value' => WeighingCorrectionRequest::where('requested_by', $user->id)->count(),
                'note' => 'Riwayat permintaan akun ini',
            ];
        }

        if ($canAccessApprovals) {
            $metrics[] = [
                'label' => 'Menunggu persetujuan',
                'value' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingApproval->value,
                    TransactionStatus::ReverificationRequired->value,
                ])->count(),
                'note' => 'Memerlukan keputusan',
            ];
            $metrics[] = [
                'label' => 'Koreksi timbang menunggu',
                'value' => WeighingCorrectionRequest::where('status', 'pending')->count(),
                'note' => 'Permintaan koreksi',
            ];
        }

        if ($canManageInvoices || $canViewInvoiceReports) {
            $metrics[] = [
                'label' => 'Administrasi pembayaran',
                'value' => VendorInvoice::query()
                    ->where('status', '!=', 'cancelled')
                    ->where('status', '!=', 'paid')
                    ->where(function (Builder $query): void {
                        $query->whereNull('total_amount')
                            ->orWhereRaw("total_amount > (SELECT COALESCE(SUM(amount), 0) FROM vendor_invoice_payments WHERE vendor_invoice_payments.vendor_invoice_id = vendor_invoices.id AND status = 'paid')");
                    })
                    ->count(),
                'note' => 'Invoice dengan sisa tagihan',
            ];
            $metrics[] = [
                'label' => 'Tagihan dengan jatuh tempo',
                'value' => VendorInvoice::query()
                    ->where('status', '!=', 'cancelled')
                    ->where('status', '!=', 'paid')
                    ->whereNotNull('due_date')
                    ->where(function (Builder $query): void {
                        $query->whereNull('total_amount')
                            ->orWhereRaw("total_amount > (SELECT COALESCE(SUM(amount), 0) FROM vendor_invoice_payments WHERE vendor_invoice_payments.vendor_invoice_id = vendor_invoices.id AND status = 'paid')");
                    })
                    ->count(),
                'note' => 'Invoice terbuka; sisa hari tampil di laporan',
            ];
        }

        return view('workspace.dashboard', [
            'canViewTransactions' => $canViewTransactions,
            'canCreateTransactions' => $canCreateTransactions,
            'canManageDocuments' => $canManageDocuments,
            'canVerifyDocuments' => $canVerifyDocuments,
            'canAccessWeighing' => $canAccessWeighing,
            'canRecordWeighing' => $canRecordWeighing,
            'canRequestWeighingCorrection' => $canRequestWeighingCorrection,
            'canAccessApprovals' => $canAccessApprovals,
            'canViewReports' => $canViewReports,
            'canExportReports' => $canExportReports,
            'canManageInvoices' => $canManageInvoices,
            'canViewInvoiceReports' => $canViewInvoiceReports,
            'metrics' => $metrics,
            'transactions' => $canViewTransactions
                ? TransportTransaction::with(['vendor', 'wasteType'])
                    ->whereIn('status', $activeStatuses)
                    ->orderBy('scheduled_at')
                    ->limit(8)
                    ->get()
                : collect(),
            'waitingForWeighing' => $canAccessWeighing
                ? TransportTransaction::with(['vendor', 'wasteType', 'currentWeighing'])
                    ->whereIn('status', [
                        TransactionStatus::AwaitingWeighing->value,
                        TransactionStatus::AwaitingTareVerification->value,
                        TransactionStatus::AwaitingGrossWeighing->value,
                        TransactionStatus::AwaitingGrossVerification->value,
                        TransactionStatus::SupervisorRejected->value,
                    ])
                    ->orderBy('scheduled_at')
                    ->limit(8)
                    ->get()
                : collect(),
            'isWeighingRole' => $isWeighingRole,
            'weighingStatusFilters' => WeighingStatus::filters(),
            'selectedWeighingStatus' => $weighingStatus,
            'weighingSearch' => $weighingSearch,
            'weighingList' => $weighingList,
            'weighingNeedAction' => $waitingForWeighingQuery,
            'weighingMetricCounts' => $isWeighingRole ? [
                'waiting_tare' => TransportTransaction::where('status', TransactionStatus::AwaitingWeighing)->count(),
                'waiting_tare_verification' => TransportTransaction::where('status', TransactionStatus::AwaitingTareVerification)->count(),
                'waiting_gross' => TransportTransaction::where('status', TransactionStatus::AwaitingGrossWeighing)->count(),
                'waiting_gross_verification' => TransportTransaction::where('status', TransactionStatus::AwaitingGrossVerification)->count(),
                'waiting_supervisor' => TransportTransaction::whereIn('status', [TransactionStatus::AwaitingApproval, TransactionStatus::ReverificationRequired])->count(),
                'approved' => TransportTransaction::where('status', TransactionStatus::Approved)->count(),
            ] : [],
            'recentApprovals' => $canAccessApprovals
                ? Approval::with(['transaction.vendor', 'approver'])->latest()->limit(8)->get()
                : collect(),
            'tonnageByCategory' => $canViewReports ? $tonnageSummary->byWasteCategory() : [],
        ]);
    }
}
