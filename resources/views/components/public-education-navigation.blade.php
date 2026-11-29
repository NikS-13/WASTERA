<nav class="public-education-nav" aria-label="Navigasi Digitalisasi dan Edukasi">
    <div class="container public-education-nav-inner">
        <span class="public-education-nav-label"><span class="pixel-map-icon" aria-hidden="true"></span> PETA MATERI</span>
        <div class="public-education-nav-links">
            <a href="{{ route('guest.education') }}" @class(['active' => request()->routeIs('guest.education')])><span aria-hidden="true">01</span> Edukasi Limbah</a>
            <a href="{{ route('guest.classification') }}" @class(['active' => request()->routeIs('guest.classification')])><span aria-hidden="true">02</span> Klasifikasi</a>
            <a href="{{ route('guest.videos') }}" @class(['active' => request()->routeIs('guest.videos')])><span aria-hidden="true">03</span> Video Edukasi</a>
            <a href="{{ route('guest.management-guide') }}" @class(['active' => request()->routeIs('guest.management-guide')])><span aria-hidden="true">04</span> Panduan Pengelolaan</a>
            <a href="{{ route('guest.glossary') }}" @class(['active' => request()->routeIs('guest.glossary')])><span aria-hidden="true">05</span> Kamus Istilah</a>
            <a href="{{ route('guest.tonnage-simulator') }}" @class(['active' => request()->routeIs('guest.tonnage-simulator')])><span aria-hidden="true">06</span> Simulasi Tonase</a>
            <a href="{{ route('guest.quiz') }}" @class(['active' => request()->routeIs('guest.quiz')])><span aria-hidden="true">07</span> Kuis</a>
            <a href="{{ route('guest.regulations') }}" @class(['active' => request()->routeIs('guest.regulations')])><span aria-hidden="true">08</span> Regulasi</a>
        </div>
    </div>
</nav>
