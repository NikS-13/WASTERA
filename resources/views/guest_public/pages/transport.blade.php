@extends('guest_public.layouts.guest')

@section('title', 'Pengangkutan Limbah')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('transport'))
    <x-public-page-sections page-key="transport" position="before" />
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Pengangkutan Limbah</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-preview-section="process"><div class="container split-content">
        <div><div class="section-kicker">{{ $pageContent['process']['eyebrow'] }}</div><h2>{{ $pageContent['process']['headline_before'] }}<br><em>{{ $pageContent['process']['headline_emphasis'] }}</em></h2><p class="body-copy">{{ $pageContent['process']['description'] }}</p><a class="button button-primary" href="{{ route('guest.flow') }}">Lihat alur sistem <span>→</span></a></div>
        <div class="process-card">
            <div class="process-card-top"><span>RINGKASAN PROSES</span><span class="process-indicator">3 TAHAP</span></div>
            <div class="process-row"><span class="process-icon">↗</span><div><b>{{ $pageContent['process']['stage_one_title'] }}</b><small>{{ $pageContent['process']['stage_one_description'] }}</small></div><span class="row-index">01</span></div>
            <div class="process-row"><span class="process-icon">⌖</span><div><b>{{ $pageContent['process']['stage_two_title'] }}</b><small>{{ $pageContent['process']['stage_two_description'] }}</small></div><span class="row-index">02</span></div>
            <div class="process-row"><span class="process-icon">✓</span><div><b>{{ $pageContent['process']['stage_three_title'] }}</b><small>{{ $pageContent['process']['stage_three_description'] }}</small></div><span class="row-index">03</span></div>
            <div class="process-footnote">Uraian ini bersifat informatif dan bukan instruksi operasional.</div>
        </div>
    </div></section>
    <section class="section section-soft" data-public-preview-section="categories"><div class="container">
        <div class="section-heading"><div><div class="section-kicker">{{ $pageContent['categories']['eyebrow'] }}</div><h2>{{ $pageContent['categories']['headline_before'] }}<br><em>{{ $pageContent['categories']['headline_emphasis'] }}</em></h2></div><p>{{ $pageContent['categories']['description'] }}</p></div>
        <div class="two-cards">
            <article class="category-card"><span class="category-pill pill-amber">B3</span><h3>Limbah B3</h3><p>{{ $pageContent['categories']['b3_description'] }}</p><a class="link-arrow" href="{{ route('guest.waste-info') }}">Informasi umum limbah <span>→</span></a></article>
            <article class="category-card"><span class="category-pill pill-green">NON-B3</span><h3>Limbah Non-B3</h3><p>{{ $pageContent['categories']['non_b3_description'] }}</p><a class="link-arrow" href="{{ route('guest.waste-info') }}">Informasi umum limbah <span>→</span></a></article>
        </div>
    </div></section>
    <section class="section slim-cta" data-public-preview-section="closing"><div class="container slim-cta-inner"><div><div class="section-kicker">{{ $pageContent['closing']['eyebrow'] }}</div><h2>{{ $pageContent['closing']['headline'] }}</h2></div><a class="button button-primary" href="{{ route('guest.flow') }}">{{ $pageContent['closing']['button_label'] }} <span>→</span></a></div></section>
    <x-public-page-sections page-key="transport" position="after" />
@endsection
