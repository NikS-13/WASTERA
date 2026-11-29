@extends('layouts.workspace')

@section('title', 'Laporan Operasional')
@section('breadcrumb', 'LAPORAN / REKAPITULASI')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">LAPORAN OPERASIONAL</span><h1>Rekapitulasi</h1><p>Ringkasan tonase dihitung dari transaksi selesai pada alur baru serta transaksi disetujui pada alur historis. Satuan berat mengikuti satuan input tanpa konversi.</p></div><div class="internal-action-toolbar">@if (auth()->user()->hasPermission('reports.export'))<a class="internal-button internal-button-secondary" href="{{ route('reports.export', request()->query()) }}">Ekspor CSV</a>@endif @if (auth()->user()->hasPermission('invoices.reports'))<a class="internal-button" href="{{ route('reports.invoices.index') }}">Biaya &amp; invoice</a>@endif</div></div>
    <section class="internal-panel">
        <form class="internal-filter internal-filter-wide" method="GET" action="{{ route('reports.index') }}">
            <label class="sr-only" for="report-from">Dari tanggal</label><input id="report-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
            <label class="sr-only" for="report-to">Sampai tanggal</label><input id="report-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
            <label class="sr-only" for="report-vendor">Vendor</label><select id="report-vendor" name="vendor_id"><option value="">Semua vendor</option>@foreach (\App\Models\Vendor::orderBy('name')->pluck('name', 'id') as $id => $name)<option value="{{ $id }}" @selected((string) ($filters['vendor_id'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select>
            <label class="sr-only" for="report-category">Kategori</label><select id="report-category" name="category"><option value="">B3 dan Non-B3</option><option value="B3" @selected(($filters['category'] ?? '') === 'B3')>B3</option><option value="Non-B3" @selected(($filters['category'] ?? '') === 'Non-B3')>Non-B3</option></select>
            <label class="sr-only" for="report-status">Status transaksi</label><select id="report-status" name="status"><option value="">Semua status</option>@foreach (\App\Enums\TransactionStatus::options() as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select>
            <label class="sr-only" for="report-tonnage-difference">Selisih tonase</label><select id="report-tonnage-difference" name="tonnage_difference"><option value="">Semua selisih</option><option value="different" @selected(($filters['tonnage_difference'] ?? '') === 'different')>Hanya ada selisih</option></select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan filter</button>
        </form>
    </section>
    <section class="internal-tonnage-summary internal-section-gap">
        <article><span>Total pengangkutan selesai / disetujui historis</span><strong>{{ number_format($reportableTransactionCount) }}</strong><small>Transaksi dengan penimbangan Netto lengkap</small></article>
        @foreach (['B3', 'Non-B3'] as $category)
            @php($row = $summary->get($category))
            <article><span>Tonase aktual {{ $category }} · transaksi selesai / disetujui historis</span><strong>{{ number_format((float) ($row->actual_tonnage ?? 0), 3, ',', '.') }}</strong><small>Tonase dokumen {{ number_format((float) ($row->document_tonnage ?? 0), 3, ',', '.') }} · Selisih {{ number_format((float) ($row->tonnage_difference ?? 0), 3, ',', '.') }}</small></article>
        @endforeach
        <article><span>Transaksi dengan selisih tonase</span><strong>{{ number_format($transactionsWithDifference) }}</strong><small>Netto aktual berbeda dari tonase dokumen; belum menerapkan ambang toleransi.</small></article>
        <p>Transaksi alur baru baru masuk rekap setelah selesai; transaksi dengan status persetujuan lama tetap dipertahankan dalam rekap historis.</p>
    </section>
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">PERFORMA VENDOR</span><h2>Biaya dan ketepatan kedatangan</h2></div></div>
        <p class="internal-field-help">Keterlambatan dihitung dari jadwal terhadap kedatangan yang benar-benar dicatat. Kendaraan yang belum tiba setelah jadwal ditampilkan terpisah. Nilai biaya hanya ditampilkan untuk akun yang memiliki akses laporan invoice.</p>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Vendor</th><th>Jumlah pengangkutan</th><th>Kedatangan terlambat</th><th>Total keterlambatan (menit)</th><th>Belum tiba setelah jadwal</th>@if ($canViewVendorCosts)<th>Pengangkutan dengan biaya</th><th>Total biaya layanan tercatat</th>@endif</tr></thead>
            <tbody>
                @forelse ($vendorPerformance as $performance)
                    <tr>
                        <td data-label="Vendor">{{ $performance->vendor_name }}</td>
                        <td data-label="Jumlah pengangkutan">{{ number_format((int) $performance->transaction_count) }}</td>
                        <td data-label="Kedatangan terlambat">{{ number_format((int) $performance->late_arrival_count) }}</td>
                        <td data-label="Total keterlambatan">{{ number_format((int) $performance->arrival_delay_minutes) }}</td>
                        <td data-label="Belum tiba setelah jadwal">{{ number_format((int) $performance->overdue_without_arrival) }}</td>
                        @if ($canViewVendorCosts)
                            <td data-label="Pengangkutan dengan biaya">{{ number_format((int) $performance->transactions_with_cost) }}</td>
                            <td data-label="Total biaya layanan">Rp {{ number_format((float) $performance->service_cost_total, 2, ',', '.') }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="{{ $canViewVendorCosts ? 7 : 5 }}">Belum ada pengangkutan sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">RINCIAN</span><h2>Transaksi terfilter</h2></div></div>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Nomor</th><th>Jadwal</th><th>Kedatangan aktual</th><th>Vendor</th><th>Jenis limbah</th><th>Dokumen</th><th>Aktual</th><th>Selisih</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($transactions as $transaction)
                    <tr><td data-label="Nomor">@if (auth()->user()->hasPermission('transactions.view'))                    <a class="internal-table-link" href="{{ route('transactions.show', $transaction->id) }}">{{ $transaction->transaction_number }}</a>@else{{ $transaction->transaction_number }}@endif</td><td data-label="Jadwal">{{ \Illuminate\Support\Carbon::parse($transaction->scheduled_at)->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td><td data-label="Kedatangan aktual">{{ $transaction->arrived_at ? \Illuminate\Support\Carbon::parse($transaction->arrived_at)->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : 'Belum dicatat' }}@if ($transaction->arrival_delay_minutes > 0)<br><small>Terlambat {{ number_format((int) $transaction->arrival_delay_minutes) }} menit</small>@endif</td><td data-label="Vendor">{{ $transaction->vendor_name }}</td><td data-label="Jenis limbah">{{ $transaction->waste_type }} · {{ $transaction->waste_category }}</td><td data-label="Dokumen">{{ $transaction->document_tonnage !== null ? number_format((float) $transaction->document_tonnage, 3, ',', '.') : '—' }}</td><td data-label="Aktual">{{ $transaction->net_weight !== null ? number_format((float) $transaction->net_weight, 3, ',', '.') : '—' }}</td><td data-label="Selisih">{{ $transaction->tonnage_difference !== null ? number_format((float) $transaction->tonnage_difference, 3, ',', '.') : '—' }}</td><td data-label="Status">{{ $transaction->status_label }}</td></tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="9">Tidak ada transaksi sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="internal-pagination">{{ $transactions->links() }}</div>
    </section>
@endsection
