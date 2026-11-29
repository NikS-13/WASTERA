@extends('guest_public.layouts.guest')

@section('title', 'Pengelolaan Limbah Terintegrasi')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('home'))
    <x-public-page-sections page-key="home" position="before" />
    <section class="hero" data-public-preview-section="hero">
        <div class="hero-orb hero-orb-one"></div>
        <div class="hero-orb hero-orb-two"></div>
        <div class="container hero-grid">
            <div class="hero-copy">
                <div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div>
                <h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1>
                <p class="hero-lead">{{ $pageContent['hero']['lead'] }}</p>
                <div class="hero-actions">
                    <a class="button button-primary" href="{{ route('guest.login') }}">Login</a>
                    <a class="button button-text" href="{{ route('guest.flow') }}">Kenali alur sistem <span aria-hidden="true">→</span></a>
                </div>
                <div class="hero-trust"><span class="trust-symbol">◎</span> {{ $pageContent['hero']['trust_note'] }}</div>
            </div>
            <div class="hero-visual">
                <div class="visual-caption"><span class="caption-icon">↗</span><span><b>{{ $pageContent['hero']['visual_title'] }}</b><small>{{ $pageContent['hero']['visual_description'] }}</small></span></div>
                <div class="visual-stage">
                    <div class="orbit orbit-one" aria-hidden="true">
                        <span class="orbit-satellite satellite-truck"><span class="visual-leaf"><svg viewBox="0 0 24 24" fill="none"><path d="M3 6.5h11v10H3zM14 10h4l3 3v3.5h-7z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M6.5 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM18 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z" fill="currentColor"/><path d="M14 10v3h7" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg></span></span>
                        <span class="orbit-satellite satellite-record"><span class="visual-leaf"><svg viewBox="0 0 24 24" fill="none"><path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M14 4v4h4M8.5 12h6M8.5 15.5h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="m15 17 1.5 1.5 3-3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span></span>
                    </div>
                    <div class="orbit orbit-two" aria-hidden="true">
                        <span class="orbit-satellite satellite-scale"><span class="visual-leaf"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v17M6 20h12M5 7h14M5 7l-3 6h6L5 7ZM19 7l-3 6h6l-3-6Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 4.5h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span></span>
                        <span class="orbit-satellite satellite-recap"><span class="visual-leaf"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19.5h16M6.5 16V11M12 16V5M17.5 16V8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="m5 8 5-3 4 2 5-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span></span>
                    </div>
                    <div class="core-symbol"><img src="{{ asset('images/wastera-icon-hd.png') }}" alt="Logo Wastera"></div>
                    <div class="floating-step step-top"><span>01</span> {{ $pageContent['hero']['step_one'] }}</div>
                    <div class="floating-step step-bottom"><span>02</span> {{ $pageContent['hero']['step_two'] }}</div>
                </div>
                <div class="visual-footer"><span class="mini-line"></span> TERINTEGRASI &amp; TERLACAK <span class="mini-dots">•••</span></div>
            </div>
        </div>
        <div class="hero-bottom container"><span>{{ $pageContent['hero']['bottom_note'] }}</span><span class="hero-scroll">Gulir untuk menjelajah <b>↓</b></span></div>
    </section>

    <section class="section section-intro" data-public-preview-section="about">
        <div class="container intro-grid">
            <div><div class="section-kicker">{{ $pageContent['about']['eyebrow'] }}</div><h2>{{ $pageContent['about']['headline_before'] }}<br><em>{{ $pageContent['about']['headline_emphasis'] }}</em></h2></div>
            <div class="intro-text">
                <p>{{ $pageContent['about']['description'] }}</p>
                <a class="link-arrow" href="{{ route('guest.transport') }}">{{ $pageContent['about']['link_label'] }} <span>→</span></a>
            </div>
        </div>
        <div class="container benefit-row">
            <article class="benefit-card"><span class="card-index">01 / PENCATATAN</span><div class="benefit-icon icon-green">⌁</div><h3>Pencatatan lebih rapi</h3><p>Informasi perjalanan dan penimbangan disusun dalam alur yang konsisten.</p></article>
            <article class="benefit-card"><span class="card-index">02 / PEMANTAUAN</span><div class="benefit-icon icon-sand">◷</div><h3>Mudah ditelusuri</h3><p>Tahap pencatatan yang jelas membantu pengguna memahami proses.</p></article>
            <article class="benefit-card"><span class="card-index">03 / REKAPITULASI</span><div class="benefit-icon icon-blue">▥</div><h3>Ringkasan terukur</h3><p>Data terverifikasi dapat disajikan sebagai ringkasan tonase.</p></article>
        </div>
    </section>

    <section class="section section-dark" data-public-preview-section="features">
        <div class="container">
            <div class="section-heading light-heading">
                <div><div class="section-kicker">{{ $pageContent['features']['eyebrow'] }}</div><h2>{{ $pageContent['features']['headline_before'] }}<br><em>{{ $pageContent['features']['headline_emphasis'] }}</em></h2></div>
                <p>{{ $pageContent['features']['intro'] }}</p>
            </div>
            <div class="feature-list">
                <a class="feature-item" href="{{ route('guest.transport') }}"><span class="feature-number">01</span><span class="feature-title">{{ $pageContent['features']['feature_one_title'] }}</span><span class="feature-desc">{{ $pageContent['features']['feature_one_description'] }}</span><span class="feature-arrow">↗</span></a>
                <a class="feature-item" href="{{ route('guest.flow') }}"><span class="feature-number">02</span><span class="feature-title">{{ $pageContent['features']['feature_two_title'] }}</span><span class="feature-desc">{{ $pageContent['features']['feature_two_description'] }}</span><span class="feature-arrow">↗</span></a>
                <a class="feature-item" href="{{ route('guest.recap') }}"><span class="feature-number">03</span><span class="feature-title">{{ $pageContent['features']['feature_three_title'] }}</span><span class="feature-desc">{{ $pageContent['features']['feature_three_description'] }}</span><span class="feature-arrow">↗</span></a>
            </div>
        </div>
    </section>

    <section class="section section-soft" data-public-preview-section="learning">
        <div class="container">
            <div class="section-heading">
                <div><div class="section-kicker">{{ $pageContent['learning']['eyebrow'] }}</div><h2>{{ $pageContent['learning']['headline_before'] }}<br><em>{{ $pageContent['learning']['headline_emphasis'] }}</em></h2></div>
                <p>{{ $pageContent['learning']['intro'] }}</p>
            </div>
            <div class="education-card-grid">
                <article class="education-card"><span class="category-pill pill-green">EDUKASI</span><h3>{{ $pageContent['learning']['card_one_title'] }}</h3><p>{{ $pageContent['learning']['card_one_description'] }}</p><a class="link-arrow" href="{{ route('guest.education') }}">Buka materi edukasi <span>→</span></a></article>
                <article class="education-card"><span class="category-pill pill-amber">PANDUAN</span><h3>{{ $pageContent['learning']['card_two_title'] }}</h3><p>{{ $pageContent['learning']['card_two_description'] }}</p><a class="link-arrow" href="{{ route('guest.management-guide') }}">Lihat panduan umum <span>→</span></a></article>
            </div>
            <div class="education-inline-links"><a class="button button-secondary" href="{{ route('guest.videos') }}">Video Edukasi</a><a class="button button-secondary" href="{{ route('guest.articles') }}">Artikel dan Informasi</a><a class="button button-secondary" href="{{ route('guest.quiz') }}">Coba kuis</a></div>
        </div>
    </section>

    <section class="section section-cta" data-public-preview-section="registered-users">
        <div class="container cta-panel">
            <div class="cta-decoration">W</div>
            <div><div class="section-kicker">{{ $pageContent['registered-users']['eyebrow'] }}</div><h2>{{ $pageContent['registered-users']['headline_before'] }}<br><em>{{ $pageContent['registered-users']['headline_emphasis'] }}</em></h2><p>{{ $pageContent['registered-users']['description'] }}</p></div>
            <a class="button button-light" href="{{ route('guest.login') }}">Login</a>
        </div>
    </section>
    <x-public-page-sections page-key="home" position="after" />
@endsection
