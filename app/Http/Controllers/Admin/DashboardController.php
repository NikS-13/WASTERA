<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorRate;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Models\WeighingCorrectionRequest;
use App\Services\OperationalTonnageSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, OperationalTonnageSummary $tonnageSummary): View
    {
        $user = $request->user();
        $canManageAdmins = $user->hasPermission('admins.manage');
        $canViewUsers = $user->hasPermission('users.view');
        $canCreateUsers = $user->hasPermission('users.create');
        $canViewTransactions = $user->hasPermission('transactions.view');
        $canManageDocuments = $user->hasPermission('documents.manage');
        $canVerifyDocuments = $user->hasPermission('documents.verify');
        $canAccessWeighing = $user->hasPermission('weighing.access');
        $canRequestWeighingCorrection = $user->hasPermission('weighing.correction');
        $canViewApprovals = $user->hasPermission('approvals.access');
        $canManageInvoices = $user->hasPermission('invoices.manage');
        $canViewInvoiceReports = $user->hasPermission('invoices.reports');
        $canViewReports = $user->hasPermission('reports.view');
        $canViewActivity = $user->hasPermission('activity.view');
        $metrics = [];

        if ($canManageAdmins) {
            $metrics[] = ['label' => 'Total Administrator', 'value' => User::where('role', Role::Admin->value)->count(), 'note' => 'Akun Administrator'];
        }

        if ($canViewUsers) {
            $operationalUsers = User::where('role', '!=', Role::Admin->value);
            $metrics[] = ['label' => 'Total pengguna', 'value' => (clone $operationalUsers)->count(), 'note' => 'Akun petugas terdaftar'];
            $metrics[] = ['label' => 'Akun aktif', 'value' => (clone $operationalUsers)->where('is_active', true)->count(), 'note' => 'Dapat masuk ke sistem'];
            $metrics[] = ['label' => 'Akun nonaktif', 'value' => (clone $operationalUsers)->where('is_active', false)->count(), 'note' => 'Akses masuk dibatasi'];
        }

        foreach ([
            'master-data.vendors.manage' => ['Vendor', Vendor::class],
            'master-data.waste-types.manage' => ['Barang/Material', WasteType::class],
            'master-data.vehicles.manage' => ['Kendaraan', Vehicle::class],
            'master-data.locations.manage' => ['Lokasi', Location::class],
            'master-data.vendor-rates.manage' => ['Tarif vendor', VendorRate::class],
        ] as $permission => [$label, $model]) {
            if ($user->hasPermission($permission)) {
                $metrics[] = ['label' => $label, 'value' => $model::count(), 'note' => 'Data referensi'];
            }
        }

        if ($user->hasPermission('master-data.vehicles.manage')) {
            $metrics[] = ['label' => 'Sopir', 'value' => Driver::count(), 'note' => 'Data referensi'];
        }

        if ($user->hasPermission('master-data.locations.manage')) {
            $metrics[] = ['label' => 'Perusahaan', 'value' => Company::count(), 'note' => 'Data referensi'];
            $metrics[] = ['label' => 'Gudang', 'value' => Warehouse::count(), 'note' => 'Data referensi'];
        }

        if ($canViewTransactions) {
            $metrics[] = [
                'label' => 'Pengangkutan aktif',
                'value' => TransportTransaction::whereNotIn('status', [
                    TransactionStatus::Approved->value,
                    TransactionStatus::Completed->value,
                    TransactionStatus::Rejected->value,
                    TransactionStatus::Cancelled->value,
                ])->count(),
                'note' => 'Tidak termasuk status final',
            ];
        }

        if ($canViewApprovals) {
            $metrics[] = [
                'label' => 'Menunggu persetujuan',
                'value' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingApproval->value,
                    TransactionStatus::ReverificationRequired->value,
                ])->count(),
                'note' => 'Memerlukan keputusan',
            ];
        }

        if ($canManageDocuments || $canVerifyDocuments) {
            $metrics[] = [
                'label' => 'Dokumen perlu diperiksa',
                'value' => TransportDocument::latestVersion()
                    ->whereIn('verification_status', ['pending', 'needs_revision'])
                    ->count(),
                'note' => 'Hanya versi terbaru',
            ];
        }

        if ($canAccessWeighing) {
            $metrics[] = [
                'label' => 'Menunggu penimbangan',
                'value' => TransportTransaction::whereIn('status', [
                    TransactionStatus::AwaitingWeighing->value,
                    TransactionStatus::AwaitingTareVerification->value,
                    TransactionStatus::AwaitingGrossWeighing->value,
                    TransactionStatus::AwaitingGrossVerification->value,
                    TransactionStatus::SupervisorRejected->value,
                ])->count(),
                'note' => 'Antrean timbang',
            ];
        }

        if ($canRequestWeighingCorrection) {
            $metrics[] = [
                'label' => 'Permintaan koreksi saya',
                'value' => WeighingCorrectionRequest::where('requested_by', $user->id)->count(),
                'note' => 'Riwayat permintaan akun ini',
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

        return view('admin.dashboard', [
            'canManageAdmins' => $canManageAdmins,
            'canViewUsers' => $canViewUsers,
            'canCreateUsers' => $canCreateUsers,
            'canViewRoles' => $user->hasPermission('roles.view'),
            'canViewReports' => $canViewReports,
            'canViewActivity' => $canViewActivity,
            'metrics' => $metrics,
            'tonnageByCategory' => $canViewReports ? $tonnageSummary->byWasteCategory() : [],
            'activities' => $canViewActivity ? AuditLog::with('user')->latest()->limit(8)->get() : collect(),
        ]);
    }
}
