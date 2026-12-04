<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorRate;
use App\Models\WasteType;
use App\Models\WeighingCorrectionRequest;
use App\Models\WeighingRecord;
use App\Services\OperationalTonnageSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, OperationalTonnageSummary $tonnageSummary): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->clearPermissionCache();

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
            TransactionStatus::RevisionRequired->value,
            TransactionStatus::SupervisorRejected->value,
            TransactionStatus::ReverificationRequired->value,
        ];
        $metrics = [];

        if ($user->hasPermission('admins.manage')) {
            $metrics[] = $this->metric(
                'administrators',
                'Total Administrator',
                User::query()->where('role', Role::Admin->value)->count(),
                'Akun Administrator',
            );
        }

        if ($user->hasPermission('users.view')) {
            $users = User::query()->where('role', '!=', Role::Admin->value);
            $metrics[] = $this->metric('users', 'Total pengguna', (clone $users)->count(), 'Akun petugas terdaftar');
            $metrics[] = $this->metric('active_users', 'Akun aktif', (clone $users)->where('is_active', true)->count(), 'Dapat masuk ke sistem');
            $metrics[] = $this->metric('inactive_users', 'Akun nonaktif', (clone $users)->where('is_active', false)->count(), 'Akses masuk dibatasi');
        }

        foreach ([
            'master-data.vendors.manage' => ['vendors', 'Vendor', Vendor::class],
            'master-data.waste-types.manage' => ['waste_types', 'Barang/Material', WasteType::class],
            'master-data.vehicles.manage' => ['vehicles', 'Kendaraan', Vehicle::class],
            'master-data.locations.manage' => ['locations', 'Lokasi', Location::class],
            'master-data.vendor-rates.manage' => ['vendor_rates', 'Tarif vendor', VendorRate::class],
        ] as $permission => [$key, $label, $model]) {
            if ($user->hasPermission($permission)) {
                $metrics[] = $this->metric($key, $label, $model::query()->count(), 'Data referensi');
            }
        }

        $canViewTransactions = $user->hasPermission('transactions.view');
        if ($canViewTransactions) {
            $metrics[] = $this->metric(
                'active_transport',
                'Pengangkutan aktif',
                TransportTransaction::query()->whereIn('status', $activeStatuses)->count(),
                'Belum mencapai status final',
            );
            $metrics[] = $this->metric(
                'late_arrivals',
                'Kedatangan terlambat',
                TransportTransaction::query()->where('arrival_delay_minutes', '>', 0)->count(),
                'Dihitung dari jadwal dan waktu kedatangan yang dicatat',
            );
        }

        if ($user->hasPermission('documents.manage') || $user->hasPermission('documents.verify')) {
            $metrics[] = $this->metric(
                'documents_to_review',
                'Dokumen perlu diperiksa',
                TransportDocument::query()
                    ->latestVersion()
                    ->whereIn('verification_status', ['pending', 'needs_revision'])
                    ->count(),
                'Hanya versi dokumen terbaru',
            );
        }

        if ($user->hasPermission('weighing.access')) {
            $metrics[] = $this->metric(
                'my_weighing_records',
                'Catatan timbang saya',
                WeighingRecord::query()->where('weighed_by', $user->id)->count(),
                'Riwayat input akun ini',
            );
        }

        if ($user->hasPermission('weighing.correction')) {
            $metrics[] = $this->metric(
                'my_correction_requests',
                'Permintaan koreksi saya',
                WeighingCorrectionRequest::query()->where('requested_by', $user->id)->count(),
                'Riwayat permintaan akun ini',
            );
        }

        if ($user->hasPermission('approvals.access')) {
            $metrics[] = $this->metric(
                'pending_approvals',
                'Menunggu persetujuan',
                TransportTransaction::query()->whereIn('status', [
                    TransactionStatus::AwaitingApproval->value,
                    TransactionStatus::ReverificationRequired->value,
                ])->count(),
                'Memerlukan keputusan',
            );
            $metrics[] = $this->metric(
                'pending_corrections',
                'Koreksi timbang menunggu',
                WeighingCorrectionRequest::query()->where('status', 'pending')->count(),
                'Permintaan koreksi',
            );
        }

        if ($user->hasPermission('invoices.manage') || $user->hasPermission('invoices.reports')) {
            $openInvoices = VendorInvoice::query()
                ->whereNotIn('status', ['cancelled', 'paid'])
                ->where(function (Builder $query): void {
                    $query->whereNull('total_amount')
                        ->orWhereRaw("total_amount > (SELECT COALESCE(SUM(amount), 0) FROM vendor_invoice_payments WHERE vendor_invoice_payments.vendor_invoice_id = vendor_invoices.id AND status = 'paid')");
                });

            $metrics[] = $this->metric(
                'open_invoices',
                'Administrasi pembayaran',
                (clone $openInvoices)->count(),
                'Invoice dengan sisa tagihan',
            );
            $metrics[] = $this->metric(
                'invoices_with_due_dates',
                'Tagihan dengan jatuh tempo',
                (clone $openInvoices)->whereNotNull('due_date')->count(),
                'Invoice terbuka dengan jatuh tempo',
            );
        }

        $data = [
            'metrics' => $metrics,
            'transactions' => $canViewTransactions
                ? TransportTransaction::query()
                    ->with(['vendor:id,name', 'wasteType:id,name,category', 'currentWeighing:id,transport_transaction_id,net_weight'])
                    ->whereIn('status', $activeStatuses)
                    ->orderBy('scheduled_at')
                    ->limit(8)
                    ->get()
                    ->map(static fn (TransportTransaction $transaction): array => [
                        'id' => $transaction->getKey(),
                        'transaction_number' => $transaction->transaction_number,
                        'status' => $transaction->status->value,
                        'scheduled_at' => $transaction->scheduled_at?->toISOString(),
                        'vendor' => $transaction->vendor?->name,
                        'waste_type' => $transaction->wasteType?->name,
                        'waste_category' => $transaction->wasteType?->category,
                        'net_weight' => $transaction->currentWeighing?->net_weight,
                    ])
                    ->values()
                : [],
        ];

        if ($user->hasPermission('reports.view')) {
            $data['tonnage_by_category'] = $tonnageSummary->byWasteCategory();
        }

        return response()->json(['data' => $data]);
    }

    /**
     * @return array{key: string, label: string, value: int, note: string}
     */
    private function metric(string $key, string $label, int $value, string $note): array
    {
        return compact('key', 'label', 'value', 'note');
    }
}
