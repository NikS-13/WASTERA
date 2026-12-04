@extends('layouts.workspace')

@section('title', $canAccessQueue ? 'Antrean Penimbangan' : 'Koreksi Hasil Timbang')
@section('breadcrumb', $canAccessQueue ? 'TIMBANG / ANTREAN' : 'TIMBANG / KOREKSI')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">PETUGAS TIMBANG</span><h1>{{ $canAccessQueue ? 'Antrean penimbangan' : 'Koreksi hasil timbang' }}</h1><p>Catat dan verifikasi Tara sebelum pemuatan, lalu catat serta verifikasi Bruto. Setiap tahap menghasilkan PDF terpisah.</p></div></div>
    @if ($canAccessQueue)
        <form method="GET" action="{{ route('weighing.index') }}" class="internal-filter-form" aria-label="Filter penimbangan">
            <label for="weighing-search">Pencarian</label>
            <input id="weighing-search" name="search" type="search" value="{{ $search }}" placeholder="Nomor IML, vendor, polisi, atau barang">
            <label for="weighing-status">Status</label>
            <select id="weighing-status" name="status">
                @foreach ($statusFilters as $value => $label)
                    <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="internal-button" type="submit">Terapkan</button>
        </form>
        <section class="internal-panel">
            @include('petugas_timbang.weighing.queue-table', ['transactions' => $transactions])
            <div class="internal-pagination">{{ $transactions->links() }}</div>
        </section>
    @endif
    @if ($canViewApprovedResults)
        <section class="internal-panel {{ $canAccessQueue ? 'internal-section-gap' : '' }}">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">RIWAYAT TIMBANG</span><h2>Hasil yang telah disetujui Supervisor</h2></div></div>
            <div class="internal-table-wrap"><table class="internal-table">
                <thead><tr><th>Nomor transaksi</th><th>Vendor</th><th>Jadwal</th><th>Netto aktif</th><th></th></tr></thead>
                <tbody>
                    @forelse ($correctionTransactions as $transaction)
                        <tr>
                            <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                            <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                            <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                            <td data-label="Netto aktif (Kg)">{{ \App\Support\WeightFormatter::format($transaction->currentWeighing->net_weight) }}</td>
                            <td data-label="Tindakan">
                                @if (auth()->user()->hasPermission('documents.download'))
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', [$transaction, $transaction->currentWeighing]) }}">Bukti timbang</a>
                                @endif
                                @if (auth()->user()->hasPermission('weighing.record'))
                                    <a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Lihat atau ubah hasil</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="5">Tidak ada hasil timbang disetujui yang menunggu koreksi.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="internal-pagination">{{ $correctionTransactions->links() }}</div>
            <p class="internal-field-help">Nilai yang direvisi membatalkan verifikasi sebelumnya dan harus diverifikasi kembali sebelum persetujuan akhir Supervisor.</p>
        </section>
    @endif
@endsection
