<div class="internal-table-wrap"><table class="internal-table">
    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor IML / Transaksi</th><th>Vendor</th><th>Kendaraan</th><th>Nama Barang</th><th>Status penimbangan</th><th>Tindakan berikutnya</th><th></th></tr></thead>
    <tbody>
        @forelse ($transactions as $transaction)
            <tr>
                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                <td data-label="Nomor IML / Transaksi"><strong>{{ $transaction->iml_number ?: 'Belum ada IML' }}</strong><br><small>{{ $transaction->transaction_number }}</small></td>
                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                <td data-label="Kendaraan">{{ $transaction->vehicle->plate_number }}</td>
                <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                <td data-label="Status penimbangan"><span class="internal-status-pill">{{ \App\Support\WeighingStatus::label($transaction) }}</span></td>
                <td data-label="Tindakan berikutnya">{{ \App\Support\WeighingStatus::nextAction($transaction) }}</td>
                <td data-label="Tindakan">
                    <a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a>
                </td>
            </tr>
        @empty
            <tr><td class="internal-table-empty" colspan="9">Belum ada transaksi yang menunggu penimbangan.</td></tr>
        @endforelse
    </tbody>
</table></div>
