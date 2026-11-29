@extends('layouts.workspace')

@section('title', 'Pengajuan Data Referensi')
@section('breadcrumb', 'PENGAJUAN DATA REFERENSI')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">DATA REFERENSI</span>
            <h1>Pengajuan Data Referensi</h1>
            <p>Lihat status dan riwayat pengajuan yang Anda kirimkan. Perubahan Master Data hanya diproses oleh Administrator.</p>
        </div>
        @if (auth()->user()->hasPermission('master-data.proposals.submit'))
            <a class="internal-button" href="{{ route('operasional.master-data-proposals.create') }}" data-open-internal-form data-modal-title="Buat pengajuan data">Buat pengajuan</a>
        @endif
    </div>

    <section class="internal-panel">
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Tanggal</th><th>Jenis</th><th>Kategori</th><th>Status</th><th>Detail</th></tr></thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        <tr>
                            <td data-label="Tanggal">{{ $proposal->submitted_at->format('d-m-Y H:i') }}</td>
                            <td data-label="Jenis">{{ $proposal->typeLabel() }}</td>
                            <td data-label="Kategori">{{ $proposal->categoryLabel() }}</td>
                            <td data-label="Status"><span @class(['internal-status-pill', 'is-active' => $proposal->status === 'approved', 'is-inactive' => $proposal->status === 'rejected'])>{{ $proposal->statusLabel() }}</span></td>
                            <td data-label="Detail"><a class="internal-table-link" href="{{ route('operasional.master-data-proposals.show', $proposal) }}">Lihat detail</a></td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="5">Anda belum mengirimkan pengajuan data referensi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $proposals->links() }}</div>
    </section>
@endsection
