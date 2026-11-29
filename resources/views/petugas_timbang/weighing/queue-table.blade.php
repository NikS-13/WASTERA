<div class="internal-table-wrap"><table class="internal-table">
    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Kendaraan</th><th>Jenis limbah</th><th>Tahap</th><th></th></tr></thead>
    <tbody>
        @forelse ($transactions as $transaction)
            <tr>
                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                <td data-label="Kendaraan">{{ $transaction->vehicle->plate_number }}</td>
                <td data-label="Jenis limbah">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                <td data-label="Tahap">{{ $transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Tara · sebelum muat' : 'Bruto · setelah muat' }}</td>
                <td data-label="Tindakan">
                    <a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a>
                    @if (auth()->user()->hasPermission('weighing.record'))
                        <a class="internal-table-link" href="{{ route('weighing.create', $transaction) }}" data-open-internal-form data-modal-title="{{ ($transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto').' · '.$transaction->transaction_number }}">{{ $transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto' }}</a>
                    @else
                        <span class="internal-field-help">Akses catat timbang tidak diberikan.</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td class="internal-table-empty" colspan="8">Belum ada transaksi yang menunggu penimbangan.</td></tr>
        @endforelse
    </tbody>
</table></div>
