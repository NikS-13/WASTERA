@extends('layouts.workspace')

@section('title', 'Pengingat Invoice')
@section('breadcrumb', 'LAPORAN / PENGINGAT INVOICE')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">ADMINISTRASI PEMBAYARAN</span>
            <h1>Pengingat jatuh tempo</h1>
            <p>Pengingat invoice dengan sisa tagihan yang belum lunas.</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('reports.invoices.index') }}">Lihat laporan invoice</a>
    </div>

    <section class="internal-panel">
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Pengingat</th><th>Invoice</th><th>Vendor</th><th>Jatuh tempo</th><th>Sisa tagihan</th><th>Tanggal notifikasi</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($notifications as $notification)
                        @php($data = $notification->data)
                        <tr>
                            <td data-label="Pengingat">
                                <strong>{{ $data['title'] ?? 'Pengingat invoice' }}</strong>
                                @if ($notification->read_at === null)<br><span class="internal-status-pill is-pending">Baru</span>@endif
                                <br><small>{{ $data['message'] ?? '' }}</small>
                            </td>
                            <td data-label="Invoice">{{ $data['invoice_number'] ?? '—' }}</td>
                            <td data-label="Vendor">{{ $data['vendor_name'] ?? '—' }}</td>
                            <td data-label="Jatuh tempo">{{ $data['due_date'] ?? '—' }}</td>
                            <td data-label="Sisa tagihan">{{ $data['outstanding_amount'] ?? '—' }}</td>
                            <td data-label="Tanggal notifikasi">{{ $notification->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                            <td data-label="Aksi">
                                <form method="POST" action="{{ route('invoices.reminders.read', $notification->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="internal-button internal-button-secondary" type="submit">{{ $notification->read_at === null ? 'Tandai dibaca' : 'Sudah dibaca' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="7">Belum ada pengingat jatuh tempo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $notifications->links() }}
    </section>
@endsection
