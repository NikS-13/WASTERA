@extends('layouts.workspace')

@section('title', 'Antrean Pemeriksaan')
@section('breadcrumb', 'SUPERVISOR / PEMERIKSAAN')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">SUPERVISOR / APPROVER</span><h1>Antrean persetujuan</h1><p>Periksa Tara, Bruto, dan Netto terbaru, lalu berikan persetujuan akhir pada hasil yang benar.</p></div></div>
    <section class="internal-alert is-info">
        <strong>Persetujuan Supervisor wajib sebelum hasil digunakan sebagai tonase final.</strong>
        <span>Jika nilai timbang berubah, status final dibatalkan dan hasil terbaru harus diperiksa serta disetujui kembali.</span>
    </section>
    <section class="internal-panel">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">TRANSAKSI</span><h2>Menunggu persetujuan / persetujuan ulang</h2></div></div>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Nomor transaksi</th><th>Vendor</th><th>Tonase aktual</th><th>Tonase dokumen</th><th>Selisih</th><th>Dokumen terbaru</th><th></th></tr></thead>
            <tbody>
                @forelse ($transactions as $transaction)
                    @php($net = $transaction->currentWeighing?->net_weight)
                    @php($delta = $net !== null && $transaction->document_tonnage !== null ? (float) $net - (float) $transaction->document_tonnage : null)
                    <tr><td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td><td data-label="Vendor">{{ $transaction->vendor->name }}</td><td data-label="Tonase aktual (Kg)">{{ $net !== null ? \App\Support\WeightFormatter::format($net) : '—' }}</td><td data-label="Tonase dokumen (Kg)">{{ $transaction->document_tonnage !== null ? \App\Support\WeightFormatter::format($transaction->document_tonnage) : 'Tidak tersedia' }}</td><td data-label="Selisih (Kg)">{{ $delta !== null ? \App\Support\WeightFormatter::format($delta) : 'Tidak dapat dihitung' }}</td><td data-label="Dokumen terbaru">{{ $transaction->latestDocuments->whereIn('verification_status', ['pending', 'needs_revision'])->count() }} menunggu pemeriksaan · {{ $transaction->latestDocuments->count() }} dokumen</td><td data-label="Tindakan"><a class="internal-button internal-button-secondary" href="{{ route('transactions.show', $transaction) }}">Periksa</a></td></tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="7">Tidak ada transaksi yang menunggu persetujuan.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="internal-pagination">{{ $transactions->links() }}</div>
        <p class="internal-field-help">Nilai berat menggunakan kilogram (Kg). Data historis dipertahankan tanpa konversi.</p>
    </section>
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">KOREKSI TIMBANG</span><h2>Permintaan penimbangan ulang</h2></div></div>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Nomor transaksi</th><th>Hasil timbang</th><th>Diminta oleh</th><th>Alasan</th><th>Tindakan</th></tr></thead>
            <tbody>
                @forelse ($corrections as $correction)
                    <tr>
                        <td data-label="Nomor transaksi"><a class="internal-table-link" href="{{ route('transactions.show', $correction->transaction) }}">{{ $correction->transaction->transaction_number }}</a></td>
                        <td data-label="Hasil timbang">v{{ $correction->weighingRecord->version }} · netto {{ \App\Support\WeightFormatter::format($correction->weighingRecord->net_weight) }} Kg</td>
                        <td data-label="Diminta oleh">{{ $correction->requester->name }}</td>
                        <td data-label="Alasan">{{ $correction->request_reason }}</td>
                        <td data-label="Tindakan">
                            @if (auth()->user()->hasPermission('verification.approve'))
                                <form class="internal-correction-decision" method="POST" action="{{ route('supervisor.corrections.decide', $correction) }}">
                                    @csrf @method('PATCH')
                                    <button class="internal-button" type="submit" data-confirm="Setujui penimbangan ulang? Hasil lama tetap tersimpan.">Setujui penimbangan ulang</button>
                                </form>
                            @else
                                <span class="internal-field-help">Persetujuan tidak tersedia.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="5">Tidak ada permintaan koreksi yang menunggu.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="internal-pagination">{{ $corrections->links() }}</div>
    </section>
@endsection
