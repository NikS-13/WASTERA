@extends('layouts.workspace')

@section('title', 'Pengangkutan')
@section('breadcrumb', 'OPERASIONAL / PENGANGKUTAN')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">TRANSAKSI PENGANGKUTAN</span><h1>Pengangkutan</h1><p>Jadwal, status, dan ringkasan penimbangan dari catatan sistem.</p></div>
        @if (auth()->user()->hasPermission('transport.create'))
        <a class="internal-button" href="{{ route('transactions.create') }}" data-open-internal-form data-modal-title="Buat jadwal pengangkutan">Buat jadwal</a>
        @endif
    </div>
    <section class="internal-panel">
        <form class="internal-filter internal-filter-wide" method="GET" action="{{ route('transactions.index') }}">
            <label class="sr-only" for="transaction-q">Cari transaksi atau vendor</label><input id="transaction-q" name="q" type="search" value="{{ request('q') }}" placeholder="Cari nomor transaksi atau vendor">
            <label class="sr-only" for="transaction-status">Status</label><select id="transaction-status" name="status"><option value="">Semua status</option>@foreach ($statuses as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select>
            <label class="sr-only" for="transaction-vendor">Vendor</label><select id="transaction-vendor" name="vendor_id"><option value="">Semua vendor</option>@foreach ($vendors as $id => $name)<option value="{{ $id }}" @selected((string) request('vendor_id') === (string) $id)>{{ $name }}</option>@endforeach</select>
            <label class="sr-only" for="transaction-waste-type">Nama Barang</label><select id="transaction-waste-type" name="waste_type_id"><option value="">Semua nama barang</option>@foreach ($wasteTypeFilters as $id => $name)<option value="{{ $id }}" @selected((string) request('waste_type_id') === (string) $id)>{{ $name }}</option>@endforeach</select>
            <label class="sr-only" for="transaction-from">Dari tanggal</label><input id="transaction-from" name="from" type="date" value="{{ request('from') }}">
            <label class="sr-only" for="transaction-to">Sampai tanggal</label><input id="transaction-to" name="to" type="date" value="{{ request('to') }}">
            <button class="internal-button internal-button-secondary" type="submit">Terapkan filter</button>
        </form>
        <p class="internal-field-help">Nilai Netto ditampilkan dalam kilogram (Kg). Data historis dipertahankan tanpa konversi.</p>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor</th><th>Vendor / kendaraan</th><th>Nama Barang</th><th>Netto aktif (Kg)</th><th>Status pengangkutan</th><th>Status pembayaran</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse ($transactions as $transaction)
                    @php($vendorInvoice = $transaction->vendorInvoices->sortByDesc('created_at')->first())
                    @php($legacyInvoice = $transaction->invoices->sortByDesc('created_at')->first())
                    @php($paymentIsAvailable = $vendorInvoice !== null || $legacyInvoice !== null || $transaction->isReadyForVendorInvoice())
                    @php($paymentStatus = $vendorInvoice?->display_status ?? match ($legacyInvoice?->payment_status) {
                        'paid' => 'Lunas',
                        'pending' => 'Menunggu pembayaran',
                        'cancelled' => 'Dibatalkan',
                        'unrecorded' => 'Belum dicatat invoice',
                        default => $transaction->isReadyForVendorInvoice()
                            ? 'Belum dicatat invoice'
                            : (in_array($transaction->status, [
                                \App\Enums\TransactionStatus::Completed,
                                \App\Enums\TransactionStatus::AwaitingApproval,
                                \App\Enums\TransactionStatus::ReverificationRequired,
                            ], true) ? 'Menunggu persetujuan Supervisor' : 'Belum dapat ditagihkan'),
                    })
                    <tr>
                        <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                        <td data-label="Dibuat">{{ $transaction->created_at->timezone('Asia/Jakarta')->format('d M Y') }}<br><small>{{ $transaction->created_at->timezone('Asia/Jakarta')->format('H:i') }} WIB</small></td>
                        <td data-label="Nomor"><strong>{{ $transaction->transaction_number }}</strong></td>
                        <td data-label="Vendor / kendaraan">{{ $transaction->vendor->name }}<br><small>{{ $transaction->vehicle->plate_number }}</small></td>
                        <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                        <td data-label="Netto aktif (Kg)">{{ $transaction->currentWeighing?->net_weight !== null ? \App\Support\WeightFormatter::format($transaction->currentWeighing->net_weight) : ($transaction->status === \App\Enums\TransactionStatus::AwaitingGrossWeighing ? 'Menunggu Bruto' : '—') }}</td>
                        <td data-label="Status pengangkutan">
                            <span @class([
                                'internal-status-pill',
                                'is-completed' => in_array($transaction->status, [\App\Enums\TransactionStatus::Completed, \App\Enums\TransactionStatus::Approved], true),
                                'is-scheduled' => $transaction->status === \App\Enums\TransactionStatus::Scheduled,
                                'is-progress' => in_array($transaction->status, [\App\Enums\TransactionStatus::InTransit, \App\Enums\TransactionStatus::AwaitingWeighing, \App\Enums\TransactionStatus::AwaitingLoading, \App\Enums\TransactionStatus::AwaitingGrossWeighing, \App\Enums\TransactionStatus::AwaitingAdministration], true),
                                'is-revision' => $transaction->status === \App\Enums\TransactionStatus::RevisionRequired,
                                'is-cancelled' => in_array($transaction->status, [\App\Enums\TransactionStatus::Rejected, \App\Enums\TransactionStatus::Cancelled], true),
                                'is-approval' => $transaction->status === \App\Enums\TransactionStatus::AwaitingApproval,
                            ])>{{ $transaction->status->label() }}</span>
                        </td>
                        <td data-label="Status pembayaran">
                            <span @class([
                                'internal-status-pill',
                                'is-unavailable' => ! $paymentIsAvailable,
                                'is-paid' => in_array($paymentStatus, ['Lunas', 'Lunas (catatan lama)'], true),
                                'is-processing' => str_contains($paymentStatus, 'diproses'),
                                'is-unpaid' => in_array($paymentStatus, ['Belum dicatat invoice', 'Invoice diterima', 'Menunggu pembayaran'], true),
                                'is-review' => $paymentStatus === 'Menunggu pemeriksaan',
                                'is-overdue' => str_contains($paymentStatus, 'Terlambat'),
                                'is-cancelled' => $paymentStatus === 'Dibatalkan',
                                'is-failed' => $paymentStatus === 'Gagal/tertunda',
                                'is-partial' => $paymentStatus === 'Dibayar sebagian',
                            ])>{{ $paymentStatus }}</span>
                            @if ($vendorInvoice && $vendorInvoice->total_amount !== null && $vendorInvoice->status !== 'cancelled')
                                <small class="internal-transaction-invoice-summary">
                                    Total invoice Rp {{ number_format((float) $vendorInvoice->total_amount, 2, ',', '.') }}<br>
                                    Terbayar Rp {{ number_format((float) $vendorInvoice->paid_amount, 2, ',', '.') }} · Sisa Rp {{ number_format((float) $vendorInvoice->outstanding_amount, 2, ',', '.') }}
                                </small>
                            @elseif ($paymentIsAvailable && ! $vendorInvoice && ! $legacyInvoice)
                                <small class="internal-transaction-invoice-summary">Tagihan belum dicatat</small>
                            @endif
                        </td>
                        <td data-label="Tindakan">
                            @if (auth()->user()->hasPermission('transport.update'))
                                @if ($transaction->isEditableByOperational())
                                    <a class="internal-table-link" href="{{ route('transactions.edit', $transaction) }}" data-open-internal-form data-modal-title="Edit jadwal {{ $transaction->transaction_number }}">Edit</a>
                                @else
                                    <button
                                        class="internal-table-link"
                                        type="button"
                                        disabled
                                        title="Edit hanya tersedia untuk status Terjadwal atau Memerlukan revisi."
                                        aria-label="Edit tidak tersedia. Transaksi sedang atau telah diproses."
                                    >Edit</button>
                                @endif
                            @endif
                            <a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a>
                        </td>
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="9">Belum ada transaksi untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="internal-pagination">{{ $transactions->links() }}</div>
    </section>
@endsection
