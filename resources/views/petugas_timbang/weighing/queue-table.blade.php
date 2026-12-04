<div class="internal-table-wrap"><table class="internal-table">
    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Kendaraan</th><th>Nama Barang</th><th>Tahap</th><th></th></tr></thead>
    <tbody>
        @forelse ($transactions as $transaction)
            <tr>
                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                <td data-label="Kendaraan">{{ $transaction->vehicle->plate_number }}</td>
                <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                <td data-label="Tahap">{{ match ($transaction->status) {
                    \App\Enums\TransactionStatus::AwaitingWeighing => 'Tara · catat',
                    \App\Enums\TransactionStatus::AwaitingTareVerification => 'Tara · verifikasi',
                    \App\Enums\TransactionStatus::AwaitingGrossWeighing => 'Bruto · catat',
                    \App\Enums\TransactionStatus::AwaitingGrossVerification => 'Bruto · verifikasi',
                    \App\Enums\TransactionStatus::SupervisorRejected => 'Perlu diperbaiki',
                    default => $transaction->currentWeighing?->tare_verified_at === null ? 'Tara · verifikasi ulang' : ($transaction->currentWeighing?->gross_weight !== null && $transaction->currentWeighing?->gross_verified_at === null ? 'Bruto · verifikasi ulang' : 'Penimbangan'),
                } }}</td>
                <td data-label="Tindakan">
                    <a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a>
                    @if (auth()->user()->role === \App\Enums\Role::Weighing && auth()->user()->hasPermission('weighing.record') && ($transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing || ($transaction->status === \App\Enums\TransactionStatus::AwaitingGrossWeighing && $transaction->currentWeighing?->tare_verified_at !== null)))
                        <a class="internal-table-link" href="{{ route('weighing.create', $transaction) }}" data-open-internal-form data-modal-title="{{ ($transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto').' · '.$transaction->transaction_number }}">{{ $transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto' }}</a>
                    @else
                        <span class="internal-field-help">{{ $transaction->status === \App\Enums\TransactionStatus::SupervisorRejected ? 'Buka detail untuk memperbaiki hasil.' : 'Buka detail untuk memverifikasi hasil.' }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td class="internal-table-empty" colspan="8">Belum ada transaksi yang menunggu penimbangan.</td></tr>
        @endforelse
    </tbody>
</table></div>
