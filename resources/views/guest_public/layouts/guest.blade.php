<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f7f2">
    <meta name="description" content="Informasi publik sistem pengelolaan pengangkutan dan rekapitulasi tonase limbah B3 dan Non-B3.">
    @if (request()->attributes->get('tab_auth_context'))
        <meta name="tab-auth-context" content="{{ request()->attributes->get('tab_auth_context') }}">
    @endif
    <link rel="icon" type="image/png" href="{{ asset('images/wastera-icon.png') }}">
    <title>@yield('title', 'Wastera') — Wastera</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class([
    'transport-verification-page' => request()->routeIs('documents.public-verification'),
    'digital-education-page' => request()->routeIs('guest.digitalization', 'guest.education', 'guest.videos', 'guest.classification', 'guest.management-guide', 'guest.glossary', 'guest.regulations', 'guest.tonnage-simulator', 'guest.quiz'),
    'education-topic-hub' => request()->routeIs('guest.digitalization'),
    'education-topic-basics' => request()->routeIs('guest.education'),
    'education-topic-classification' => request()->routeIs('guest.classification'),
    'education-topic-video' => request()->routeIs('guest.videos'),
    'education-topic-guide' => request()->routeIs('guest.management-guide'),
    'education-topic-glossary' => request()->routeIs('guest.glossary'),
    'education-topic-tonnage' => request()->routeIs('guest.tonnage-simulator'),
    'education-topic-quiz' => request()->routeIs('guest.quiz'),
    'education-topic-regulations' => request()->routeIs('guest.regulations'),
])>
    <a class="skip-link" href="#konten">Lewati ke konten</a>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="{{ route('guest.home') }}" aria-label="Wastera, beranda">
                <img class="brand-logo" src="{{ asset(request()->routeIs('guest.digitalization', 'guest.education', 'guest.videos', 'guest.classification', 'guest.management-guide', 'guest.glossary', 'guest.regulations', 'guest.tonnage-simulator', 'guest.quiz') ? 'images/wastera-logo-light.png' : 'images/wastera-logo.png') }}" alt="Wastera">
            </a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" aria-label="Buka menu navigasi">
                <span></span><span></span><span></span>
            </button>
            <nav class="primary-nav" id="primary-navigation" aria-label="Navigasi utama">
                <a href="{{ route('guest.home') }}" @class(['active' => request()->routeIs('guest.home')])>Beranda</a>
                <a href="{{ route('guest.transport') }}" @class(['active' => request()->routeIs('guest.transport')])>Pengangkutan Limbah</a>
                <a href="{{ route('guest.recap') }}" @class(['active' => request()->routeIs('guest.recap')])>Rekapitulasi Tonase</a>
                <a href="{{ route('guest.flow') }}" @class(['active' => request()->routeIs('guest.flow')])>Alur Sistem</a>
                <a href="{{ route('guest.waste-info') }}" @class(['active' => request()->routeIs('guest.waste-info')])>Informasi Limbah</a>
                <a href="{{ route('guest.articles') }}" @class(['active' => request()->routeIs('guest.articles*')])>Artikel &amp; Informasi</a>
                <a href="{{ route('guest.contact') }}" @class(['active' => request()->routeIs('guest.contact')])>Kontak</a>
                <div class="nav-login-cluster">
                    <a class="nav-login" href="{{ route('guest.login') }}" data-new-auth-context>
                        <svg class="nav-login-seal" aria-hidden="true" focusable="false" viewBox="0 0 100 100" preserveAspectRatio="none">
                            <path class="nav-login-rope-shadow" d="M0 73L27 94H73L100 73 M50 94V100"></path>
                            <path class="nav-login-rope-core" d="M0 73L27 94H73L100 73 M50 94V100"></path>
                            <path class="nav-login-rope-highlight" d="M0 73L27 94H73L100 73 M50 94V100"></path>
                        </svg>
                        <span class="nav-login-label">Login</span>
                    </a>
                    <span class="nav-login-tether" aria-hidden="true"></span>
                    <a class="nav-digitalization {{ request()->routeIs('guest.digitalization', 'guest.education', 'guest.videos', 'guest.classification', 'guest.management-guide', 'guest.glossary', 'guest.regulations', 'guest.tonnage-simulator', 'guest.quiz') ? 'active' : '' }}" href="{{ route('guest.digitalization') }}">
                        <span class="pixel-gateway-icon" aria-hidden="true">
                            <i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i>
                        </span>
                        <span>Digitalisasi &amp; Edukasi</span>
                        <span class="pixel-gateway-arrow pixel-action-marker" aria-hidden="true"></span>
                    </a>
                </div>
            </nav>
            @include('components.user-guide-panel')
        </div>
    </header>

    @if (request()->routeIs('guest.digitalization', 'guest.education', 'guest.videos', 'guest.classification', 'guest.management-guide', 'guest.glossary', 'guest.regulations', 'guest.tonnage-simulator', 'guest.quiz'))
        @include('components.public-education-navigation')
    @endif

    @if (request()->routeIs('guest.digitalization', 'guest.education', 'guest.videos', 'guest.classification', 'guest.management-guide', 'guest.glossary', 'guest.regulations', 'guest.tonnage-simulator', 'guest.quiz'))
        <aside class="reading-return-panel container" data-reading-return-panel data-hub-url="{{ route('guest.digitalization') }}" hidden aria-label="Kembali ke kartu belajar">
            <div class="reading-return-copy">
                <span class="reading-return-stamp" aria-hidden="true"></span>
                <div>
                    <strong data-reading-return-title>Kartu belajarmu masih menunggu</strong>
                    <p data-reading-return-message>Pilihan dek akan tetap terbuka. Setelah kembali, kamu bisa memilih untuk menyegel kartu atau membiarkannya terbuka.</p>
                </div>
            </div>
            <a class="button button-primary reading-return-link" data-reading-return-link href="{{ route('guest.digitalization') }}">
                <span class="reading-return-icon" aria-hidden="true"></span> Kembali ke kartu
            </a>
        </aside>
    @endif

    <main id="konten">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container footer-main">
            <div class="footer-brand">
                <a class="brand brand-light" href="{{ route('guest.home') }}">
                    <img class="brand-logo brand-logo-light" src="{{ asset('images/wastera-logo-light.png') }}" alt="Wastera">
                </a>
                <p>Informasi publik mengenai sistem pencatatan pengangkutan dan rekapitulasi tonase limbah.</p>
            </div>
            <div class="footer-links">
                <strong>Jelajahi</strong>
                <a href="{{ route('guest.transport') }}">Pengangkutan Limbah</a>
                <a href="{{ route('guest.recap') }}">Rekapitulasi Tonase</a>
                <a href="{{ route('guest.digitalization') }}">Digitalisasi &amp; Edukasi</a>
                <a href="{{ route('guest.education') }}">Edukasi Limbah</a>
                <a href="{{ route('guest.videos') }}">Video Edukasi</a>
                <a href="{{ route('guest.management-guide') }}">Panduan Pengelolaan</a>
                <a href="{{ route('guest.flow') }}">Alur Sistem</a>
                <a href="{{ route('guest.articles') }}">Artikel &amp; Informasi</a>
            </div>
            <div class="footer-links">
                <strong>Informasi</strong>
                <a href="{{ route('guest.classification') }}">Klasifikasi Limbah</a>
                <a href="{{ route('guest.glossary') }}">Kamus Limbah</a>
                <a href="{{ route('guest.regulations') }}">Regulasi</a>
                <a href="{{ route('guest.tonnage-simulator') }}">Simulasi Tonase</a>
                <a href="{{ route('guest.quiz') }}">Kuis Edukasi</a>
                <a href="{{ route('guest.contact') }}">Kontak</a>
                <a href="{{ route('guest.login') }}" data-new-auth-context>Login</a>
                <span class="footer-note">Konten publik · Tidak memuat data operasional</span>
            </div>
        </div>
        <div class="container footer-bottom">
            <span>© {{ date('Y') }} Wastera · Sistem informasi pengelolaan limbah</span>
            <span>Informasi publik tidak menampilkan data operasional.</span>
        </div>
    </footer>
</body>
</html>
