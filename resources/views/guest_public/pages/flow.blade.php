@extends('guest_public.layouts.guest')

@section('title', 'Alur Sistem')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('flow'))
    <x-public-page-sections page-key="flow" position="before" />
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Alur Sistem</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section flow-section"><div class="container">
        <div class="flow-intro" data-public-preview-section="intro"><div class="section-kicker">{{ $pageContent['intro']['eyebrow'] }}</div><p>{{ $pageContent['intro']['description'] }}</p></div>
        <ol class="management-timeline guest-flow-timeline">
            @foreach (range(0, 9) as $stepNumber)
                @php($step = $pageContent[sprintf('step-%02d', $stepNumber)])
                <li data-public-preview-section="step-{{ sprintf('%02d', $stepNumber) }}"><span>{{ sprintf('%02d', $stepNumber) }}</span><div><small>{{ $step['caption'] }}</small><h2>{{ $step['title'] }}</h2><p>{{ $step['description'] }}</p></div></li>
            @endforeach
        </ol>
        <div class="flow-note"><span>✳</span><div><b>Gambaran publik, tanpa data operasional.</b><p>Halaman ini tidak menampilkan jadwal, transaksi, dokumen, vendor, atau hasil timbang aktual.</p></div></div>
    </div></section>
    <section class="section section-soft" data-public-preview-section="summary"><div class="container split-content split-reverse">
        <div class="flow-quote"><span class="quote-mark">“</span><p>{{ $pageContent['summary']['quote'] }}</p><span class="quote-line"></span><small>PRINSIP INFORMASI TERINTEGRASI</small></div>
        <div><div class="section-kicker">{{ $pageContent['summary']['eyebrow'] }}</div><h2>{{ $pageContent['summary']['headline_before'] }}<br><em>{{ $pageContent['summary']['headline_emphasis'] }}</em></h2><p class="body-copy">{{ $pageContent['summary']['description'] }}</p></div>
    </div></section>
    <x-public-page-sections page-key="flow" position="after" />
@endsection
