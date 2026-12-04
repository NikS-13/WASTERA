@extends('layouts.workspace')

@section('title', 'Pemantauan Supervisor')
@section('breadcrumb', 'SUPERVISOR / RINGKASAN')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">SUPERVISOR / APPROVER</span><h1>Pemantauan persetujuan</h1><p>Tinjau tonase, selisih, dokumen, dan permintaan koreksi tanpa mengubah hasil timbang.</p></div>
        @if ($canAccessApprovals)
            <a class="internal-button" href="{{ route('supervisor.approvals.index') }}">Buka antrean pemeriksaan</a>
        @endif
    </div>
    <section class="internal-metric-grid">
        @if ($canAccessApprovals)
            <article class="internal-metric"><span>Menunggu persetujuan</span><strong>{{ number_format($metrics['awaitingApproval']) }}</strong><small>Keputusan Supervisor diperlukan</small></article>
            <article class="internal-metric"><span>Persetujuan dengan selisih ≠ 0</span><strong>{{ number_format($metrics['nonZeroDifferences']) }}</strong><small>Hanya informasi, tanpa toleransi otomatis</small></article>
            <article class="internal-metric"><span>Memerlukan revisi</span><strong>{{ number_format($metrics['revisionRequired']) }}</strong><small>Catatan revisi tersimpan</small></article>
            <article class="internal-metric"><span>Koreksi timbang menunggu</span><strong>{{ number_format($metrics['pendingCorrections']) }}</strong><small>Keputusan untuk koreksi saja</small></article>
        @endif
        @if ($canVerifyDocuments)
            <article class="internal-metric"><span>Dokumen menunggu</span><strong>{{ number_format($metrics['pendingDocuments']) }}</strong><small>Belum diperiksa Supervisor</small></article>
        @endif
    </section>
    @if ($canViewReports)
        <section class="internal-tonnage-summary">
            @foreach ($tonnageByCategory as $category => $totals)
                <article class="internal-tonnage-chart"><span>Tonase disetujui · {{ $category }} (Kg)</span><strong>{{ \App\Support\WeightFormatter::format($totals['actual']) }} aktual</strong><div class="internal-chart-row"><span>Aktual</span><div class="internal-chart-track"><i class="is-actual" style="width: {{ $totals['actual_percent'] }}%"></i></div></div><div class="internal-chart-row"><span>Dokumen</span><div class="internal-chart-track"><i class="is-document" style="width: {{ $totals['document_percent'] }}%"></i></div></div><small>Selisih {{ \App\Support\WeightFormatter::format($totals['difference']) }} Kg · tanpa ambang otomatis</small></article>
            @endforeach
            <p>Hanya transaksi berstatus disetujui yang dihitung; nilai berat menggunakan kilogram (Kg) dan perbedaan nilai tidak otomatis mengubah keputusan.</p>
        </section>
    @endif
    @if ($canAccessApprovals)
        <section class="internal-panel">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">KEPUTUSAN TERBARU</span><h2>Riwayat persetujuan</h2></div></div>
            <div class="internal-table-wrap"><table class="internal-table">
                <thead><tr><th>Waktu</th><th>Jadwal dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Keputusan</th><th>Selisih</th><th>Supervisor</th></tr></thead>
                <tbody>
                    @forelse ($recentApprovals as $approval)
                        <tr><td data-label="Waktu">{{ $approval->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td><td data-label="Jadwal dibuat">{{ $approval->transaction->created_at ? $approval->transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td><td data-label="Nomor transaksi"><a class="internal-table-link" href="{{ route('transactions.show', $approval->transaction) }}">{{ $approval->transaction->transaction_number }}</a></td><td data-label="Vendor">{{ $approval->transaction->vendor->name }}</td><td data-label="Keputusan">{{ $approval->decision->label() }}</td><td data-label="Selisih (Kg)">{{ $approval->tonnage_difference !== null ? \App\Support\WeightFormatter::format($approval->tonnage_difference) : 'Tidak dihitung' }}</td><td data-label="Supervisor">{{ $approval->approver->name }}</td></tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="7">Belum ada keputusan Supervisor.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endif
    @unless ($canAccessApprovals || $canVerifyDocuments || $canViewReports)
        <div class="internal-empty"><strong>Gunakan menu yang tersedia di sidebar untuk membuka modul yang telah diberikan.</strong></div>
    @endunless
@endsection
