<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $canViewVendorCosts = $request->user()->hasPermission('invoices.reports')
            || $request->user()->hasPermission('invoices.manage');
        $summary = $this->reportableTonnageQuery($filters)
            ->selectRaw('waste_types.category as category')
            ->selectRaw('COUNT(DISTINCT transport_transactions.id) as transaction_count')
            ->selectRaw('COALESCE(SUM(weighing_records.net_weight), 0) as actual_tonnage')
            ->selectRaw('COALESCE(SUM(transport_transactions.document_tonnage), 0) as document_tonnage')
            ->selectRaw('COALESCE(SUM(CASE WHEN transport_transactions.document_tonnage IS NULL THEN 0 ELSE weighing_records.net_weight - transport_transactions.document_tonnage END), 0) as tonnage_difference')
            ->groupBy('waste_types.category')
            ->get()
            ->keyBy('category');
        $reportableTransactionCount = (int) $summary->sum('transaction_count');

        $transactions = $this->transactionQuery($filters)
            ->orderByDesc('transport_transactions.scheduled_at')
            ->paginate(25)
            ->withQueryString();
        $transactionsWithDifference = (clone $this->transactionQuery($filters))
            ->whereNotNull('transport_transactions.document_tonnage')
            ->whereNotNull('weighing_records.net_weight')
            ->whereColumn('weighing_records.net_weight', '<>', 'transport_transactions.document_tonnage')
            ->count();

        return view('workspace.reports.index', [
            'filters' => $filters,
            'summary' => $summary,
            'reportableTransactionCount' => $reportableTransactionCount,
            'transactionsWithDifference' => $transactionsWithDifference,
            'vendorPerformance' => $this->vendorPerformanceQuery($filters, $canViewVendorCosts)->get(),
            'canViewVendorCosts' => $canViewVendorCosts,
            'transactions' => $transactions,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $fileName = 'wastera-rekap-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                throw new \RuntimeException('CSV report stream could not be opened.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Nomor transaksi',
                'Jadwal (WIB)',
                'Kedatangan aktual (WIB)',
                'Keterlambatan (menit)',
                'Vendor',
                'Kendaraan',
                'Kategori limbah',
                'Jenis limbah',
                'Lokasi asal',
                'Lokasi tujuan',
                'Tonase dokumen (satuan belum ditentukan)',
                'Bruto (satuan belum ditentukan)',
                'Tara (satuan belum ditentukan)',
                'Tonase aktual (satuan belum ditentukan)',
                'Selisih tonase (satuan belum ditentukan)',
                'Status',
            ], ',', '"', '');

            $this->transactionQuery($filters)
                ->orderBy('transport_transactions.id')
                ->chunkById(500, function ($records) use ($output): void {
                    foreach ($records as $record) {
                        fputcsv($output, [
                            $this->safeCsvCell($record->transaction_number),
                            $this->toJakartaDateTime($record->scheduled_at),
                            $this->toJakartaDateTime($record->arrived_at),
                            $record->arrival_delay_minutes,
                            $this->safeCsvCell($record->vendor_name),
                            $this->safeCsvCell($record->vehicle_plate),
                            $record->waste_category,
                            $this->safeCsvCell($record->waste_type),
                            $this->safeCsvCell($record->origin_name),
                            $this->safeCsvCell($record->destination_name),
                            $record->document_tonnage,
                            $record->gross_weight,
                            $record->tare_weight,
                            $record->net_weight,
                            $record->tonnage_difference,
                            $record->status_label,
                        ], ',', '"', '');
                    }
                }, 'transport_transactions.id', 'id');

            fclose($output);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
            'category' => ['nullable', Rule::in(['B3', 'Non-B3'])],
            'status' => ['nullable', Rule::in(array_keys(TransactionStatus::options()))],
            'tonnage_difference' => ['nullable', Rule::in(['different'])],
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function transactionQuery(array $filters): Builder
    {
        return DB::table('transport_transactions')
            ->join('vendors', 'vendors.id', '=', 'transport_transactions.vendor_id')
            ->join('vehicles', 'vehicles.id', '=', 'transport_transactions.vehicle_id')
            ->join('waste_types', 'waste_types.id', '=', 'transport_transactions.waste_type_id')
            ->join('locations as origin', 'origin.id', '=', 'transport_transactions.origin_location_id')
            ->join('locations as destination', 'destination.id', '=', 'transport_transactions.destination_location_id')
            ->leftJoin('weighing_records', function ($join): void {
                $join->on('weighing_records.transport_transaction_id', '=', 'transport_transactions.id')
                    ->where('weighing_records.status', '=', 'current');
            })
            ->select([
                'transport_transactions.id',
                'transport_transactions.transaction_number',
                'transport_transactions.scheduled_at',
                'transport_transactions.arrived_at',
                'transport_transactions.arrival_delay_minutes',
                'transport_transactions.document_tonnage',
                'transport_transactions.status',
                'vendors.name as vendor_name',
                'vehicles.plate_number as vehicle_plate',
                'waste_types.category as waste_category',
                'waste_types.name as waste_type',
                'origin.name as origin_name',
                'destination.name as destination_name',
                'weighing_records.gross_weight',
                'weighing_records.tare_weight',
                'weighing_records.net_weight',
            ])
            ->selectRaw('CASE WHEN transport_transactions.document_tonnage IS NULL OR weighing_records.net_weight IS NULL THEN NULL ELSE weighing_records.net_weight - transport_transactions.document_tonnage END as tonnage_difference')
            ->selectRaw("CASE transport_transactions.status WHEN 'scheduled' THEN 'Terjadwal' WHEN 'in_transit' THEN 'Dalam perjalanan' WHEN 'awaiting_weighing' THEN 'Menunggu Tara' WHEN 'awaiting_loading' THEN 'Menunggu pemuatan' WHEN 'awaiting_gross_weighing' THEN 'Menunggu Bruto' WHEN 'awaiting_administration' THEN 'Menunggu administrasi' WHEN 'completed' THEN 'Selesai' WHEN 'awaiting_approval' THEN 'Menunggu persetujuan' WHEN 'revision_required' THEN 'Memerlukan revisi' WHEN 'approved' THEN 'Disetujui' WHEN 'rejected' THEN 'Ditolak' ELSE 'Dibatalkan' END as status_label")
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '>=',
                Carbon::parse($date, 'Asia/Jakarta')->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '<',
                Carbon::parse($date, 'Asia/Jakarta')->addDay()->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int $vendorId) => $query->where('transport_transactions.vendor_id', $vendorId))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('waste_types.category', $category))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('transport_transactions.status', $status))
            ->when(($filters['tonnage_difference'] ?? null) === 'different', function (Builder $query): void {
                $query->whereNotNull('transport_transactions.document_tonnage')
                    ->whereNotNull('weighing_records.net_weight')
                    ->whereColumn('weighing_records.net_weight', '<>', 'transport_transactions.document_tonnage');
            });
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function vendorPerformanceQuery(array $filters, bool $includeCosts): Builder
    {
        $query = DB::table('transport_transactions')
            ->join('vendors', 'vendors.id', '=', 'transport_transactions.vendor_id')
            ->join('waste_types', 'waste_types.id', '=', 'transport_transactions.waste_type_id')
            ->when($includeCosts, function (Builder $query): void {
                $unlinkedLegacyCosts = DB::table('invoices')
                    ->whereNotNull('invoices.service_cost')
                    ->whereNotExists(function (Builder $query): void {
                        $query->selectRaw('1')
                            ->from('vendor_invoice_transactions')
                            ->whereColumn('vendor_invoice_transactions.legacy_invoice_id', 'invoices.id');
                    })
                    ->select('transport_transaction_id')
                    ->selectRaw('service_cost as service_cost_total');
                $costRows = DB::table('vendor_invoice_transactions')
                    ->whereNotNull('service_cost')
                    ->select('transport_transaction_id')
                    ->selectRaw('service_cost as service_cost_total')
                    ->unionAll($unlinkedLegacyCosts);
                $costs = DB::query()
                    ->fromSub($costRows, 'trip_cost_rows')
                    ->select('transport_transaction_id')
                    ->selectRaw('SUM(service_cost_total) as service_cost_total')
                    ->groupBy('transport_transaction_id');

                $query->leftJoinSub($costs, 'vendor_trip_costs', function ($join): void {
                    $join->on('vendor_trip_costs.transport_transaction_id', '=', 'transport_transactions.id');
                });
            })
            ->select([
                'vendors.id as vendor_id',
                'vendors.name as vendor_name',
            ])
            ->selectRaw('COUNT(DISTINCT transport_transactions.id) as transaction_count')
            ->selectRaw('SUM(CASE WHEN transport_transactions.arrival_delay_minutes > 0 THEN 1 ELSE 0 END) as late_arrival_count')
            ->selectRaw('COALESCE(SUM(transport_transactions.arrival_delay_minutes), 0) as arrival_delay_minutes')
            ->selectRaw("SUM(CASE WHEN transport_transactions.arrived_at IS NULL AND transport_transactions.scheduled_at < ? AND transport_transactions.status NOT IN ('completed', 'approved', 'rejected', 'cancelled') THEN 1 ELSE 0 END) as overdue_without_arrival", [now()]);

        if ($includeCosts) {
            $query->selectRaw('COUNT(DISTINCT CASE WHEN vendor_trip_costs.service_cost_total IS NOT NULL THEN transport_transactions.id END) as transactions_with_cost')
                ->selectRaw('COALESCE(SUM(vendor_trip_costs.service_cost_total), 0) as service_cost_total');
        } else {
            $query->selectRaw('NULL as transactions_with_cost')
                ->selectRaw('NULL as service_cost_total');
        }

        return $query
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '>=',
                Carbon::parse($date, 'Asia/Jakarta')->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '<',
                Carbon::parse($date, 'Asia/Jakarta')->addDay()->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int $vendorId) => $query->where('transport_transactions.vendor_id', $vendorId))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('waste_types.category', $category))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('transport_transactions.status', $status))
            ->when(($filters['tonnage_difference'] ?? null) === 'different', function (Builder $query): void {
                $query->join('weighing_records', function ($join): void {
                    $join->on('weighing_records.transport_transaction_id', '=', 'transport_transactions.id')
                        ->where('weighing_records.status', '=', 'current');
                })
                    ->whereNotNull('transport_transactions.document_tonnage')
                    ->whereNotNull('weighing_records.net_weight')
                    ->whereColumn('weighing_records.net_weight', '<>', 'transport_transactions.document_tonnage');
            })
            ->groupBy('vendors.id', 'vendors.name')
            ->orderBy('vendors.name');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function reportableTonnageQuery(array $filters): Builder
    {
        return DB::table('transport_transactions')
            ->join('waste_types', 'waste_types.id', '=', 'transport_transactions.waste_type_id')
            ->leftJoin('weighing_records', function ($join): void {
                $join->on('weighing_records.transport_transaction_id', '=', 'transport_transactions.id')
                    ->where('weighing_records.status', '=', 'current');
            })
            ->whereIn('transport_transactions.status', [
                TransactionStatus::Approved->value,
                TransactionStatus::Completed->value,
            ])
            ->whereNotNull('weighing_records.net_weight')
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '>=',
                Carbon::parse($date, 'Asia/Jakarta')->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where(
                'transport_transactions.scheduled_at',
                '<',
                Carbon::parse($date, 'Asia/Jakarta')->addDay()->startOfDay()->utc()->toDateTimeString(),
            ))
            ->when($filters['vendor_id'] ?? null, function (Builder $query, int $vendorId): void {
                $query->where('transport_transactions.vendor_id', $vendorId);
            })
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('waste_types.category', $category))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('transport_transactions.status', $status))
            ->when(($filters['tonnage_difference'] ?? null) === 'different', function (Builder $query): void {
                $query->whereNotNull('transport_transactions.document_tonnage')
                    ->whereColumn('weighing_records.net_weight', '<>', 'transport_transactions.document_tonnage');
            });
    }

    private function safeCsvCell(?string $value): ?string
    {
        if ($value !== null && preg_match('/^\s*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    private function toJakartaDateTime(?string $dateTime): ?string
    {
        return $dateTime !== null
            ? Carbon::parse($dateTime)->timezone('Asia/Jakarta')->format('Y-m-d H:i:s')
            : null;
    }
}
