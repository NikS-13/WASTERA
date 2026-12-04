@extends('layouts.workspace')

@section('title', 'Ringkasan Operasional')
@section('breadcrumb', 'OPERASIONAL / RINGKASAN')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">PETUGAS OPERASIONAL</span><h1>Ringkasan pengangkutan</h1><p>Jadwal, dokumen, verifikasi, dan administrasi tagihan dari data tersimpan.</p></div>
        @if ($canManageTransactions)
            <a class="internal-button" href="{{ route('transactions.create') }}" data-open-internal-form data-modal-title="Buat jadwal pengangkutan">Buat jadwal</a>
        @endif
    </div>
    <section class="internal-metric-grid">
        @if ($canViewTransactions)
            <article class="internal-metric"><span>Jadwal pengangkutan</span><strong>{{ number_format($metrics['scheduled']) }}</strong><small>Menunggu keberangkatan</small></article>
            <article class="internal-metric"><span>Pengangkutan aktif</span><strong>{{ number_format($metrics['active']) }}</strong><small>Belum mencapai status final</small></article>
            <article class="internal-metric"><span>Jadwal terlewat</span><strong>{{ number_format($metrics['late']) }}</strong><small>Jadwal sudah berlalu dan belum final</small></article>
            <article class="internal-metric"><span>Menunggu Supervisor</span><strong>{{ number_format($metrics['awaitingApproval']) }}</strong><small>Antrean pemeriksaan</small></article>
        @endif
        @if ($canViewDocuments)
            <article class="internal-metric"><span>Dokumen belum lengkap</span><strong>{{ number_format($metrics['incompleteDocuments']) }}</strong><small>Tidak ada dokumen atau masih diperiksa</small></article>
        @endif
        @if ($hasInvoiceAccess)
            <article class="internal-metric"><span>Administrasi pembayaran</span><strong>{{ number_format($metrics['unrecordedInvoices']) }}</strong><small>Invoice dengan sisa tagihan</small></article>
            <article class="internal-metric"><span>Tagihan dengan jatuh tempo</span><strong>{{ number_format($metrics['dueDateInvoices']) }}</strong><small>Sisa hari ditampilkan pada laporan invoice</small></article>
        @endif
    </section>
    @if ($canViewReports)
        <section class="internal-tonnage-summary">
            @foreach ($tonnageByCategory as $category => $totals)
                <article class="internal-tonnage-chart"><span>Tonase disetujui · {{ $category }} (Kg)</span><strong>{{ \App\Support\WeightFormatter::format($totals['actual']) }} aktual</strong><div class="internal-chart-row"><span>Aktual</span><div class="internal-chart-track"><i class="is-actual" style="width: {{ $totals['actual_percent'] }}%"></i></div></div><div class="internal-chart-row"><span>Dokumen</span><div class="internal-chart-track"><i class="is-document" style="width: {{ $totals['document_percent'] }}%"></i></div></div><small>Tonase terverifikasi saja · selisih {{ \App\Support\WeightFormatter::format($totals['difference']) }} Kg</small></article>
            @endforeach
            <p>Angka hanya mencakup transaksi yang disetujui dan ditampilkan dalam kilogram (Kg).</p>
        </section>
    @endif
    @if ($canViewTransactions)
        <section class="internal-panel">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">JADWAL TERDEKAT</span><h2>Pengangkutan aktif</h2></div><a class="internal-table-link" href="{{ route('transactions.index') }}">Semua pengangkutan</a></div>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Nama Barang</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($transactions as $transaction)
                            <tr>
                                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                                <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                                <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                                <td data-label="Status"><span class="internal-status-pill">{{ $transaction->status->label() }}</span></td>
                                <td data-label="Detail"><a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="7">Belum ada jadwal aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    @unless ($canViewTransactions || $canViewDocuments || $hasInvoiceAccess || $canViewReports)
        <div class="internal-empty"><strong>Ringkasan belum tersedia untuk hak akses akun ini.</strong><p>Gunakan menu yang tersedia di sidebar untuk membuka modul yang telah diberikan.</p></div>
    @endunless
@endsection
