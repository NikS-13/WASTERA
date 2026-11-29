@extends('guest_public.layouts.guest')

@section('title', 'Rekapitulasi Tonase')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('recap'))
    <x-public-page-sections page-key="recap" position="before" />
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Rekapitulasi Tonase</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section recap-section" data-public-preview-section="dashboard"><div class="container">
        <div class="recap-dashboard">
            <div class="dashboard-head"><div><span class="dashboard-eyebrow">RINGKASAN REKAPITULASI</span><h2>{{ $pageContent['dashboard']['title'] }}</h2></div><span class="dashboard-period">Informasi umum</span></div>
            <div class="stat-grid">
                <article class="stat-card"><span>Ringkasan total</span><strong>Total tonase</strong><div class="stat-note">Akumulasi netto untuk periode pelaporan.</div></article>
                <article class="stat-card"><span>Kategori limbah</span><strong>B3</strong><div class="stat-note">Dikelompokkan menurut pencatatan yang telah diverifikasi.</div></article>
                <article class="stat-card"><span>Kategori limbah</span><strong>Non-B3</strong><div class="stat-note">Dikelompokkan menurut pencatatan yang telah diverifikasi.</div></article>
            </div>
            <div class="chart-card">
                <div class="chart-head"><div><b>{{ $pageContent['dashboard']['chart_title'] }}</b><small>{{ $pageContent['dashboard']['chart_description'] }}</small></div></div>
                <div class="report-preview"><div><span class="report-icon">▤</span><div><b>{{ $pageContent['dashboard']['report_title'] }}</b><small>{{ $pageContent['dashboard']['report_description'] }}</small></div></div></div>
            </div>
        </div>
    </div></section>
    <section class="section slim-cta"><div class="container slim-cta-inner"><div><div class="section-kicker">BAGAIMANA DATA TERBENTUK?</div><h2>Ikuti alur pencatatan sampai rekapitulasi.</h2></div><a class="button button-primary" href="{{ route('guest.flow') }}">Lihat alur sistem <span>→</span></a></div></section>
    <x-public-page-sections page-key="recap" position="after" />
@endsection
