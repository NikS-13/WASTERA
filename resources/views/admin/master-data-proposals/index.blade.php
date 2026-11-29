@extends('layouts.admin')

@section('title', 'Pengajuan Data')
@section('breadcrumb', 'MASTER DATA / PENGAJUAN')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">PENGELOLAAN MASTER DATA</span>
            <h1>Pengajuan Data</h1>
            <p>{{ $pendingCount }} pengajuan menunggu pemeriksaan Administrator.</p>
        </div>
        <form method="GET" action="{{ route('admin.master-data-proposals.index') }}" class="internal-filter">
            <label class="sr-only" for="proposal-status">Status pengajuan</label>
            <select id="proposal-status" name="status">
                <option value="">Semua status</option>
                <option value="pending" @selected(request('status') === 'pending')>Menunggu persetujuan</option>
                <option value="approved" @selected(request('status') === 'approved')>Disetujui</option>
                <option value="rejected" @selected(request('status') === 'rejected')>Ditolak</option>
            </select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan</button>
        </form>
    </div>
    <section class="internal-panel">
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Pengajuan</th><th>Pengaju</th><th>Tanggal</th><th>Status</th><th>Detail</th></tr></thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        <tr>
                            <td data-label="Pengajuan">{{ $proposal->typeLabel() }} {{ $proposal->categoryLabel() }}</td>
                            <td data-label="Pengaju">{{ $proposal->submitter?->name ?? 'Akun dihapus' }}</td>
                            <td data-label="Tanggal">{{ $proposal->submitted_at->format('d-m-Y H:i') }}</td>
                            <td data-label="Status"><span @class(['internal-status-pill', 'is-active' => $proposal->status === 'approved', 'is-inactive' => $proposal->status === 'rejected'])>{{ $proposal->statusLabel() }}</span></td>
                            <td data-label="Detail"><a class="internal-table-link" href="{{ route('admin.master-data-proposals.show', $proposal) }}">Periksa</a></td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="5">Belum ada pengajuan data referensi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $proposals->links() }}</div>
    </section>
@endsection
