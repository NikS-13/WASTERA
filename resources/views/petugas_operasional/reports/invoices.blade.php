@extends('layouts.workspace')

@section('title', 'Biaya & Invoice')
@section('breadcrumb', 'LAPORAN / BIAYA & INVOICE')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">ADMINISTRASI PEMBAYARAN</span><h1>Biaya dan tagihan vendor</h1><p>Tagihan gabungan ditampilkan sekali. Total invoice resmi tidak dibagi otomatis ke tiap transaksi; perhitungan tarif ditampilkan sebagai referensi, dan alokasi historis tetap dipertahankan. Nilai ditampilkan dalam Rupiah; pembayaran tetap melalui alur pembayaran yang tersedia.</p></div>
        @if (auth()->user()->hasPermission('invoices.reports.export'))<a class="internal-button" href="{{ route('reports.invoices.export', request()->query()) }}">Ekspor CSV</a>@endif
    </div>
    <section class="internal-panel">
        <form class="internal-filter internal-filter-wide" method="GET" action="{{ route('reports.invoices.index') }}">
            <label class="sr-only" for="invoice-from">Tanggal invoice dari</label><input id="invoice-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
            <label class="sr-only" for="invoice-to">Tanggal invoice sampai</label><input id="invoice-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
            <label class="sr-only" for="invoice-vendor">Vendor</label><select id="invoice-vendor" name="vendor_id"><option value="">Semua vendor</option>@foreach ($vendors as $vendor)<option value="{{ $vendor->id }}" @selected((string) ($filters['vendor_id'] ?? '') === (string) $vendor->id)>{{ $vendor->name }}</option>@endforeach</select>
            <label class="sr-only" for="invoice-status">Status invoice/pembayaran</label>
            <select id="invoice-status" name="payment_status">
                <option value="">Semua status</option>
                @foreach (['unrecorded' => 'Belum ada invoice', 'received' => 'Invoice diterima', 'under_review' => 'Menunggu pemeriksaan', 'awaiting_payment' => 'Menunggu pembayaran', 'payment_processing' => 'Pembayaran diproses', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Terlambat', 'failed' => 'Gagal/tertunda', 'cancelled' => 'Dibatalkan'] as $status => $label)
                    <option value="{{ $status }}" @selected(($filters['payment_status'] ?? '') === $status)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan filter</button>
        </form>
    </section>
    <section class="internal-tonnage-summary internal-section-gap">
        <article><span>Total biaya layanan historis</span><strong>Rp {{ number_format((float) $totals->service_cost_total, 2, ',', '.') }}</strong><small>Biaya layanan per transaksi yang memang pernah tercatat</small></article>
        <article><span>Total nilai tagihan</span><strong>Rp {{ number_format((float) $totals->billed_amount_total, 2, ',', '.') }}</strong><small>Setiap invoice gabungan dihitung satu kali</small></article>
        <article><span>Total pembayaran tercatat</span><strong>Rp {{ number_format((float) $totals->paid_total, 2, ',', '.') }}</strong><small>Hanya pembayaran berstatus dibayar</small></article>
        <article><span>Sisa tagihan</span><strong>Rp {{ number_format((float) $totals->outstanding_total, 2, ',', '.') }}</strong><small>{{ number_format((int) $totals->overdue_count) }} invoice melewati jatuh tempo</small></article>
    </section>
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">RINCIAN TAGIHAN</span><h2>Invoice terfilter</h2></div></div>
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Vendor / invoice</th><th>Tanggal / jatuh tempo</th><th>Transaksi dan alokasi</th><th>Total tagihan</th><th>Pembayaran</th><th>Status</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td data-label="Vendor / invoice"><strong>{{ $invoice->vendor->name }}</strong><br>{{ $invoice->invoice_number ?: 'Data lama tanpa nomor invoice' }}</td>
                            <td data-label="Tanggal / jatuh tempo">
                                {{ $invoice->invoice_date?->format('d M Y') ?: '—' }}<br>
                                <small>Jatuh tempo: {{ $invoice->due_date?->format('d M Y') ?: 'tidak dicatat' }}</small>
                                @if ($invoice->due_date && $invoice->status !== 'cancelled' && $invoice->outstanding_amount !== null && (float) $invoice->outstanding_amount > 0)
                                    @php($daysUntilDue = (int) today()->diffInDays($invoice->due_date, false))
                                    <br><strong>{{ $daysUntilDue < 0 ? 'Terlambat '.abs($daysUntilDue).' hari' : ($daysUntilDue === 0 ? 'Jatuh tempo hari ini' : 'Jatuh tempo dalam '.$daysUntilDue.' hari') }}</strong>
                                @endif
                            </td>
                            <td data-label="Transaksi dan referensi tarif">
                                @foreach ($invoice->transactions as $transaction)
                                    <div>
                                        <strong>{{ $transaction->transaction_number }}</strong>
                                        @if (isset($tariffCalculatedAmounts[$invoice->id][$transaction->id]))
                                            @if (is_numeric($transaction->pivot->tare_weight) && is_numeric($transaction->pivot->gross_weight))
                                                <br><small>Tara {{ \App\Support\WeightFormatter::format($transaction->pivot->tare_weight) }} kg · Bruto {{ \App\Support\WeightFormatter::format($transaction->pivot->gross_weight) }} kg · Netto {{ \App\Support\WeightFormatter::format($transaction->pivot->net_weight) }} kg</small>
                                            @else
                                                <br><small>Netto {{ \App\Support\WeightFormatter::format($transaction->pivot->net_weight) }} kg · data Tara/Bruto historis tidak tersedia</small>
                                            @endif
                                            <br><small>Tonase: {{ rtrim(rtrim(number_format((float) $transaction->pivot->net_weight / 1000, 3, ',', '.'), '0'), ',') }} ton × Rp{{ number_format((float) $transaction->pivot->tariff_rate, 0, ',', '.') }}/ton</small>
                                            <br><small>Tarif: Rp{{ number_format((float) $transaction->pivot->tariff_rate, 0, ',', '.') }}/ton</small>
                                            <br><small>Perhitungan tarif (referensi): Rp{{ number_format($tariffCalculatedAmounts[$invoice->id][$transaction->id] / 100, 2, ',', '.') }}</small>
                                        @endif
                                        <br><small>Alokasi historis: {{ $transaction->pivot->billed_amount !== null ? 'Rp '.number_format((float) $transaction->pivot->billed_amount, 2, ',', '.') : 'tidak dicatat per transaksi' }}</small>
                                    </div>
                                @endforeach
                                <small>Biaya layanan historis: Rp {{ number_format((float) $invoice->transactions->sum(fn ($transaction) => (float) $transaction->pivot->service_cost), 2, ',', '.') }}</small>
                            </td>
                            <td data-label="Grand Total tagihan">{{ $invoice->total_amount !== null ? 'Rp '.number_format((float) $invoice->total_amount, 2, ',', '.') : 'Belum tercatat' }}</td>
                            <td data-label="Pembayaran">Dibayar Rp {{ number_format((float) $invoice->paid_amount, 2, ',', '.') }}<br>Sisa {{ $invoice->outstanding_amount !== null ? 'Rp '.number_format((float) $invoice->outstanding_amount, 2, ',', '.') : '—' }}
                                @foreach ($invoice->payments as $payment)
                                    <br><span @class([
                                        'internal-status-pill',
                                        'is-processing' => $payment->status === 'processing',
                                        'is-paid' => $payment->status === 'paid',
                                        'is-failed' => $payment->status === 'failed',
                                    ])>{{ ['processing' => 'Diproses', 'paid' => 'Dibayar', 'failed' => 'Gagal/tertunda'][$payment->status] }} · Rp {{ number_format((float) $payment->amount, 2, ',', '.') }}</span> @if ($payment->paid_at)<small>{{ $payment->paid_at->format('d M Y') }}</small>@endif
                                    @if ($payment->evidence_path)<br><a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence.preview', [$invoice, $payment]) }}" target="_blank" rel="noopener">Lihat bukti</a> · <a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence', [$invoice, $payment]) }}">Unduh</a>@endif
                                @endforeach
                            </td>
                            <td data-label="Status">
                                <span @class([
                                    'internal-status-pill',
                                    'is-paid' => $invoice->display_status === 'Lunas',
                                    'is-partial' => $invoice->display_status === 'Dibayar sebagian',
                                    'is-processing' => str_contains($invoice->display_status, 'diproses'),
                                    'is-overdue' => str_contains($invoice->display_status, 'Terlambat'),
                                    'is-failed' => $invoice->display_status === 'Gagal/tertunda',
                                    'is-cancelled' => $invoice->display_status === 'Dibatalkan',
                                    'is-review' => $invoice->display_status === 'Menunggu pemeriksaan',
                                    'is-unpaid' => in_array($invoice->display_status, ['Invoice diterima', 'Menunggu pembayaran'], true),
                                ])>{{ $invoice->display_status }}</span>
                            </td>
                            <td data-label="Tindakan">
                                <a class="internal-table-link" href="{{ route('vendor-invoices.summary.download', $invoice) }}">Unduh rekap</a>
                                @if (auth()->user()->hasPermission('invoices.manage'))
                                    @php($representativeTransaction = $invoice->transactions->first())
                                    @if ($representativeTransaction)
                                        <a class="internal-table-link" href="{{ route('transactions.invoices.edit', [$representativeTransaction, $invoice]) }}" data-open-internal-form data-modal-title="Kelola invoice {{ $invoice->invoice_number ?: '#'.$invoice->id }} · {{ $representativeTransaction->transaction_number }}">Kelola</a>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="7">Belum ada invoice sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $invoices->links() }}</div>
    </section>
@endsection
