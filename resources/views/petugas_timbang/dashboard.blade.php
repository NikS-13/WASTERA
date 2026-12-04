@extends('layouts.workspace')

@section('title', 'Ringkasan Penimbangan')
@section('breadcrumb', 'TIMBANG / RINGKASAN')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">PETUGAS TIMBANG</span><h1>Ringkasan penimbangan</h1><p>Nilai Netto dihitung ulang oleh server dan ditampilkan dalam kilogram (Kg). Catatan timbang yang dikirim tidak dapat diedit langsung.</p></div>
        @if ($canAccessQueue)
            <a class="internal-button" href="{{ route('weighing.index') }}">Buka antrean timbang</a>
        @endif
    </div>
    @if ($canAccessQueue)
        <section class="internal-metric-grid">
            <article class="internal-metric"><span>Menunggu penimbangan</span><strong>{{ number_format($waitingCount) }}</strong><small>Transaksi yang siap ditimbang</small></article>
            <article class="internal-metric"><span>Riwayat Anda</span><strong>{{ number_format($myRecords->count()) }}</strong><small>Catatan timbang terbaru</small></article>
        </section>
        <section class="internal-panel">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">SIAP DITIMBANG</span><h2>Antrean saat ini</h2></div></div>
            @include('petugas_timbang.weighing.queue-table', ['transactions' => $waiting])
        </section>
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">RIWAYAT PRIBADI</span><h2>Catatan penimbangan terakhir</h2></div></div>
            <div class="internal-table-wrap"><table class="internal-table">
                <thead><tr><th>Waktu timbang</th><th>Nomor transaksi</th><th>Versi</th><th>Netto</th><th></th></tr></thead>
                <tbody>
                    @forelse ($myRecords as $record)
                        <tr><td data-label="Waktu timbang">{{ $record->weighed_at->format('d M Y, H:i') }}</td><td data-label="Nomor transaksi"><strong>{{ $record->transaction->transaction_number }}</strong></td><td data-label="Versi">v{{ $record->version }}</td><td data-label="Netto (Kg)">{{ $record->net_weight !== null ? \App\Support\WeightFormatter::format($record->net_weight) : 'Menunggu Bruto' }}</td><td data-label="Detail">@if (auth()->user()->hasPermission('transactions.view'))<a class="internal-table-link" href="{{ route('transactions.show', $record->transaction) }}">Detail</a>@elseif (auth()->user()->hasPermission('documents.download'))<a class="internal-table-link" href="{{ route('weighing.evidence', [$record->transaction, $record]) }}">Bukti</a>@else—@endif</td></tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="5">Anda belum memiliki catatan penimbangan.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @else
        <div class="internal-empty"><strong>Gunakan menu yang tersedia di sidebar untuk membuka modul yang telah diberikan.</strong></div>
    @endif
@endsection
