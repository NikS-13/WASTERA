@extends('layouts.admin')

@section('title', 'Dashboard Administrator')
@section('breadcrumb', 'DASHBOARD')

@section('content')
    <div class="internal-page-heading">
        <div>        <span class="internal-eyebrow">ADMINISTRATOR SISTEM</span><h1>Dashboard</h1><p>Menu dan data ringkasan mengikuti hak akses akun Administrator.</p></div>
        <div class="internal-heading-actions">
        @if ($canManageAdmins)
            <a class="internal-button internal-button-secondary" href="{{ route('admin.admins.index') }}">Kelola Admin</a>
        @endif
        @if ($canViewUsers)
            <a class="internal-button internal-button-secondary" href="{{ route('admin.users.index') }}">Kelola pengguna</a>
        @endif
        @if ($canCreateUsers)
            <a class="internal-button" href="{{ route('admin.users.create') }}" data-open-internal-form data-modal-url="{{ route('admin.users.index', ['create' => '1']) }}" data-modal-title="Tambah pengguna">Tambah pengguna</a>
        @endif
        @if ($canViewRoles)
            <a class="internal-button internal-button-secondary" href="{{ route('admin.roles.index') }}">Atur hak akses role</a>
        @endif
        @if (auth()->user()->hasPermission('digital-education.manage'))
            <a class="internal-button internal-button-secondary" href="{{ route('admin.public-content.index') }}">Kelola Digitalisasi &amp; Edukasi</a>
        @endif
        @if (auth()->user()->hasPermission('public-pages.manage'))
            <a class="internal-button internal-button-secondary" href="{{ route('admin.public-pages.index', 'home') }}">Kelola Halaman Publik</a>
        @endif
        </div>
    </div>

    @if ($metrics !== [])
        <section class="internal-metric-grid" aria-label="Ringkasan sesuai hak akses">
            @foreach ($metrics as $metric)
                <article class="internal-metric"><span>{{ $metric['label'] }}</span><strong>{{ number_format($metric['value']) }}</strong><small>{{ $metric['note'] }}</small></article>
            @endforeach
        </section>
    @endif

    @if ($canViewReports)
        <section class="internal-tonnage-summary">
            @foreach ($tonnageByCategory as $category => $totals)
                <article class="internal-tonnage-chart">
                    <span>Tonase disetujui · {{ $category }}</span>
                    <strong>{{ \App\Support\WeightFormatter::format($totals['actual']) }} Kg aktual</strong>
                    <div class="internal-chart-row"><span>Aktual</span><div class="internal-chart-track"><i class="is-actual" style="width: {{ $totals['actual_percent'] }}%"></i></div></div>
                    <div class="internal-chart-row"><span>Dokumen</span><div class="internal-chart-track"><i class="is-document" style="width: {{ $totals['document_percent'] }}%"></i></div></div>
                    <small>Dokumen {{ \App\Support\WeightFormatter::format($totals['document']) }} Kg · Selisih {{ \App\Support\WeightFormatter::format($totals['difference']) }} Kg</small>
                </article>
            @endforeach
            <p>Grafik hanya memuat transaksi yang disetujui dan ditampilkan dalam kilogram (Kg).</p>
        </section>
    @endif

    <div class="internal-panel-grid">
        @if ($canViewActivity)
            <section class="internal-panel">
                <div class="internal-panel-heading"><div><span class="internal-eyebrow">JEJAK SISTEM</span><h2>Aktivitas terbaru</h2></div><a class="internal-table-link" href="{{ route('admin.activities.index') }}">Lihat semua</a></div>
                @forelse ($activities as $activity)
                    <article class="internal-activity">
                        <span class="internal-activity-dot"></span>
                        <div><strong>{{ str_replace(['.', '_'], ' ', $activity->event) }}</strong><small>{{ $activity->user?->name ?? 'Sistem' }} · {{ $activity->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</small></div>
                    </article>
                @empty
                    <div class="internal-empty"><strong>Belum ada aktivitas tercatat</strong><p>Aktivitas penting akan muncul di sini setelah dicatat.</p></div>
                @endforelse
            </section>
        @endif
        @if ($metrics === [] && ! $canViewReports && ! $canViewActivity)
            <section class="internal-panel internal-notice-panel">
                <span class="internal-eyebrow">DASHBOARD ADMINISTRATOR</span>
                <h2>Belum ada ringkasan yang diberikan</h2>
                <p>Permission akun ini tidak mencakup ringkasan pengguna, master data, transaksi, laporan, atau aktivitas.</p>
            </section>
        @endif
    </div>
@endsection
