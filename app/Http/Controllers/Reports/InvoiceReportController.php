<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Support\VendorRateCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceReportController extends Controller
{
    public function __construct(private readonly VendorRateCalculator $vendorRateCalculator) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $query = $this->filteredQuery($filters);
        $invoices = $query
            ->with(['vendor', 'transactions', 'payments.recorder'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();
        $tariffCalculatedAmounts = [];

        foreach ($invoices as $invoice) {
            foreach ($invoice->transactions as $transaction) {
                $calculatedCents = $this->tariffCalculationCents($transaction);

                if ($calculatedCents !== null) {
                    $tariffCalculatedAmounts[$invoice->id][$transaction->id] = $calculatedCents;
                }
            }
        }

        return view('petugas_operasional.reports.invoices', [
            'filters' => $filters,
            'vendors' => Vendor::query()->orderBy('name')->get(['id', 'name']),
            'totals' => $this->totals(clone $query),
            'invoices' => $invoices,
            'tariffCalculatedAmounts' => $tariffCalculatedAmounts,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                throw new \RuntimeException('CSV invoice stream could not be opened.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Vendor',
                'Transaksi terkait',
                'Perhitungan tarif per transaksi (referensi)',
                'Nomor invoice',
                'Tanggal invoice',
                'Jatuh tempo',
                'Biaya layanan historis',
                'Total tagihan',
                'Total dibayar',
                'Sisa tagihan',
                'Status',
                'Tanggal pembayaran terakhir',
            ], ',', '"', '');

            $this->filteredQuery($filters)
                ->with(['vendor', 'transactions', 'payments'])
                ->orderBy('id')
                ->chunkById(500, function ($invoices) use ($output): void {
                    foreach ($invoices as $invoice) {
                        $paidAt = $invoice->payments
                            ->where('status', 'paid')
                            ->max('paid_at');
                        $serviceCost = $invoice->transactions->sum(
                            fn ($transaction): float => (float) $transaction->pivot->service_cost,
                        );
                        $tariffCalculations = $invoice->transactions
                            ->map(fn (TransportTransaction $transaction): ?string => $this->formatTariffCalculation($transaction))
                            ->filter()
                            ->implode('; ');

                        fputcsv($output, [
                            $this->safeCsvCell($invoice->vendor->name),
                            $this->safeCsvCell($invoice->transactions->pluck('transaction_number')->implode('; ')),
                            $this->safeCsvCell($tariffCalculations),
                            $this->safeCsvCell($invoice->invoice_number),
                            $invoice->invoice_date?->toDateString(),
                            $invoice->due_date?->toDateString(),
                            number_format($serviceCost, 2, '.', ''),
                            $invoice->total_amount,
                            $invoice->paid_amount,
                            $invoice->outstanding_amount,
                            $invoice->display_status,
                            $paidAt?->toDateString(),
                        ], ',', '"', '');
                    }
                });

            fclose($output);
        }, 'wastera-administrasi-invoice-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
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
            'payment_status' => ['nullable', Rule::in([
                'unrecorded',
                'received',
                'under_review',
                'awaiting_payment',
                'payment_processing',
                'partially_paid',
                'paid',
                'overdue',
                'failed',
                'cancelled',
            ])],
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return Builder<VendorInvoice>
     */
    private function filteredQuery(array $filters): Builder
    {
        $paidAmount = DB::table('vendor_invoice_payments')
            ->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('vendor_invoice_id', 'vendor_invoices.id')
            ->where('status', 'paid');
        $processingPayments = DB::table('vendor_invoice_payments')
            ->selectRaw('COUNT(*)')
            ->whereColumn('vendor_invoice_id', 'vendor_invoices.id')
            ->where('status', 'processing');
        $failedPayments = DB::table('vendor_invoice_payments')
            ->selectRaw('COUNT(*)')
            ->whereColumn('vendor_invoice_id', 'vendor_invoices.id')
            ->where('status', 'failed');

        return VendorInvoice::query()
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('invoice_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('invoice_date', '<=', $date))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int $vendorId) => $query->where('vendor_id', $vendorId))
            ->when($filters['payment_status'] ?? null, function (Builder $query, string $status) use ($paidAmount, $processingPayments, $failedPayments): void {
                match ($status) {
                    'paid' => $query->where(function (Builder $query) use ($paidAmount): void {
                        $query->whereRaw('vendor_invoices.status = ?', ['paid'])
                            ->orWhere(function (Builder $query) use ($paidAmount): void {
                                $query->whereNotNull('vendor_invoices.total_amount')
                                    ->whereRaw('vendor_invoices.total_amount > 0')
                                    ->whereRaw('vendor_invoices.total_amount <= ('.$paidAmount->toSql().')', $paidAmount->getBindings());
                            });
                    }),
                    'partially_paid' => $query->whereNotNull('vendor_invoices.total_amount')
                        ->whereRaw('vendor_invoices.total_amount > ('.$paidAmount->toSql().')', $paidAmount->getBindings())
                        ->whereRaw('('.$paidAmount->toSql().') > 0', $paidAmount->getBindings()),
                    'overdue' => $query->whereNotNull('vendor_invoices.total_amount')
                        ->whereNotNull('vendor_invoices.due_date')
                        ->whereDate('vendor_invoices.due_date', '<', today())
                        ->where('vendor_invoices.status', '!=', 'cancelled')
                        ->whereRaw('vendor_invoices.total_amount > ('.$paidAmount->toSql().')', $paidAmount->getBindings()),
                    'payment_processing' => $query->whereRaw('('.$processingPayments->toSql().') > 0', $processingPayments->getBindings()),
                    'failed' => $query->where('vendor_invoices.status', '!=', 'cancelled')
                        ->whereRaw('('.$failedPayments->toSql().') > 0', $failedPayments->getBindings()),
                    default => $query->where('vendor_invoices.status', $status),
                };
            });
    }

    /**
     * @param Builder<VendorInvoice> $query
     * @return object
     */
    private function totals(Builder $query): object
    {
        $payments = DB::table('vendor_invoice_payments')
            ->select('vendor_invoice_id')
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid_total")
            ->groupBy('vendor_invoice_id');
        $serviceCosts = DB::table('vendor_invoice_transactions')
            ->select('vendor_invoice_id')
            ->selectRaw('SUM(service_cost) as service_cost_total')
            ->groupBy('vendor_invoice_id');

        return $query
            ->select([])
            ->leftJoinSub($payments, 'invoice_payment_totals', function ($join): void {
                $join->on('invoice_payment_totals.vendor_invoice_id', '=', 'vendor_invoices.id');
            })
            ->leftJoinSub($serviceCosts, 'invoice_service_cost_totals', function ($join): void {
                $join->on('invoice_service_cost_totals.vendor_invoice_id', '=', 'vendor_invoices.id');
            })
            ->selectRaw('COALESCE(SUM(invoice_service_cost_totals.service_cost_total), 0) as service_cost_total')
            ->selectRaw("COALESCE(SUM(CASE WHEN vendor_invoices.status != 'cancelled' THEN vendor_invoices.total_amount ELSE 0 END), 0) as billed_amount_total")
            ->selectRaw("COALESCE(SUM(CASE WHEN vendor_invoices.status != 'cancelled' THEN invoice_payment_totals.paid_total ELSE 0 END), 0) as paid_total")
            ->selectRaw("COALESCE(SUM(CASE WHEN vendor_invoices.status = 'cancelled' OR vendor_invoices.total_amount IS NULL THEN 0 ELSE vendor_invoices.total_amount - COALESCE(invoice_payment_totals.paid_total, 0) END), 0) as outstanding_total")
            ->selectRaw("SUM(CASE WHEN vendor_invoices.due_date < ? AND vendor_invoices.status != 'cancelled' AND vendor_invoices.total_amount > COALESCE(invoice_payment_totals.paid_total, 0) THEN 1 ELSE 0 END) as overdue_count", [today()])
            ->first();
    }

    private function safeCsvCell(?string $value): ?string
    {
        if ($value !== null && preg_match('/^\s*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    private function formatTariffCalculation(TransportTransaction $transaction): ?string
    {
        $calculatedCents = $this->tariffCalculationCents($transaction);
        if ($calculatedCents === null || ! is_numeric($transaction->pivot->net_weight)) {
            return null;
        }

        $netWeight = \App\Support\WeightFormatter::format($transaction->pivot->net_weight);
        $tareWeight = is_numeric($transaction->pivot->tare_weight)
            ? \App\Support\WeightFormatter::format($transaction->pivot->tare_weight)
            : null;
        $grossWeight = is_numeric($transaction->pivot->gross_weight)
            ? \App\Support\WeightFormatter::format($transaction->pivot->gross_weight)
            : null;
        $weightDetails = $tareWeight !== null && $grossWeight !== null
            ? "Tara {$tareWeight} kg; Bruto {$grossWeight} kg; Netto {$netWeight} kg"
            : "Netto {$netWeight} kg";
        $tonnage = rtrim(rtrim(number_format((float) $transaction->pivot->net_weight / 1000, 3, ',', '.'), '0'), ',');
        $amount = intdiv($calculatedCents, 100) === $calculatedCents / 100
            ? 'Rp'.number_format(intdiv($calculatedCents, 100), 0, ',', '.')
            : 'Rp'.number_format($calculatedCents / 100, 2, ',', '.');

        return $transaction->transaction_number.': '.$weightDetails.'; '.$tonnage.' ton × Rp'
            .number_format((float) $transaction->pivot->tariff_rate, 0, ',', '.')
            .'/ton = '.$amount;
    }

    private function tariffCalculationCents(TransportTransaction $transaction): ?int
    {
        $snapshotAmount = $transaction->pivot->tariff_calculated_amount;
        if (is_numeric($snapshotAmount)) {
            $normalized = trim((string) $snapshotAmount);
            if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $normalized, $matches) === 1) {
                $whole = $matches[1];
                if (strlen($whole) <= 15) {
                    return (int) $whole * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
                }
            }

            return null;
        }

        if (! is_numeric($transaction->pivot->tariff_rate) || ! is_numeric($transaction->pivot->net_weight)) {
            return null;
        }

        return $this->vendorRateCalculator->calculateCents(
            (string) $transaction->pivot->net_weight,
            (string) $transaction->pivot->tariff_rate,
        );
    }
}
