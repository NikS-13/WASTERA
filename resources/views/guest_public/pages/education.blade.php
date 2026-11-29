@extends('guest_public.layouts.guest')

@section('title', 'Edukasi Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Edukasi Limbah</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>

    <div data-public-content-collection="education">
    <section class="section" data-public-preview-section="basics"><div class="container">
        <div class="section-heading"><div><div class="section-kicker">{{ $pageContent['basics']['eyebrow'] }}</div><h2>{{ $pageContent['basics']['headline_before'] }}<br><em>{{ $pageContent['basics']['headline_emphasis'] }}</em></h2></div><p>{{ $pageContent['basics']['description'] }}</p></div>
        <div class="education-card-grid" data-public-content-list="education">
            @foreach ($materials->whereIn('category', ['B3', 'NON-B3']) as $material)
                <article class="education-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}">
                    <span class="education-icon {{ $material->category === 'B3' ? 'education-icon-amber' : 'education-icon-green' }}" aria-hidden="true">
                        @if ($material->category === 'B3')
                            <svg viewBox="0 0 64 64" shape-rendering="crispEdges"><path fill="#895b19" d="M27 8h10v32H27zM27 46h10v10H27z"/></svg>
                        @else
                            <svg viewBox="0 0 64 64" shape-rendering="crispEdges"><path fill="#2f6644" d="M8 30h12v12h8v-8h8v-8h8v-8h12v12h-8v8h-8v8h-8v8H20v-8h-8V42H8z"/></svg>
                        @endif
                    </span>
                    <span class="category-pill {{ $material->category === 'B3' ? 'pill-amber' : 'pill-green' }}">{{ $material->category }}</span>
                    <h3>{{ $material->title }}</h3><p>{{ $material->summary }}</p>
                    @if ($material->link_url)<a class="link-arrow" href="{{ $material->link_url }}">{{ $material->body ?: 'Pelajari lebih lanjut' }} <span class="pixel-action-marker" aria-hidden="true"></span></a>@endif
                </article>
            @endforeach
        </div>
    </div></section>

    <section class="section section-soft" data-public-preview-section="risk"><div class="container education-split">
        <div><div class="section-kicker">{{ $pageContent['risk']['eyebrow'] }}</div><h2>{{ $pageContent['risk']['headline_before'] }}<br><em>{{ $pageContent['risk']['headline_emphasis'] }}</em></h2><p class="body-copy">{{ $pageContent['risk']['description_one'] }}</p><p class="body-copy">{{ $pageContent['risk']['description_two'] }}</p></div>
        <div class="education-principles" aria-label="Prinsip dasar pengelolaan limbah">
            @foreach ($materials->where('category', 'PRINSIP') as $principle)
                <article data-public-content-id="{{ $principle->id }}" data-public-content-sort-order="{{ $principle->sort_order }}"><span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><div><h3>{{ $principle->title }}</h3><p>{{ $principle->summary }}</p></div></article>
            @endforeach
        </div>
    </div></section>

    @php($additionalMaterials = $materials->reject(fn ($material) => in_array($material->category, ['B3', 'NON-B3', 'PRINSIP'], true)))
    @if ($additionalMaterials->isNotEmpty())
        <section class="section"><div class="container" data-public-content-collection="education-extra">
            <div class="section-heading"><div><div class="section-kicker">MATERI TAMBAHAN</div><h2>Belajar lebih lanjut</h2></div></div>
            <div class="education-card-grid" data-public-content-list="education-extra">
                @foreach ($additionalMaterials as $material)
                    <article class="education-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><span class="category-pill pill-green">{{ $material->category }}</span><h3>{{ $material->title }}</h3><p>{{ $material->summary }}</p><div class="public-content-body">{{ $material->body }}</div></article>
                @endforeach
            </div>
        </div></section>
    @endif

    </div>

    <section class="section section-dark" data-public-preview-section="tools"><div class="container education-tools">
        <div><div class="section-kicker">{{ $pageContent['tools']['eyebrow'] }}</div><h2>{{ $pageContent['tools']['headline_before'] }}<br><em>{{ $pageContent['tools']['headline_emphasis'] }}</em></h2><p>{{ $pageContent['tools']['description'] }}</p></div>
        <div class="education-tool-links"><a href="{{ route('guest.tonnage-simulator') }}">Simulasi tonase <span class="pixel-action-marker" aria-hidden="true"></span></a><a href="{{ route('guest.quiz') }}">Mulai kuis edukasi <span class="pixel-action-marker" aria-hidden="true"></span></a><a href="{{ route('guest.glossary') }}">Cari istilah di kamus <span class="pixel-action-marker" aria-hidden="true"></span></a></div>
    </div></section>
@endsection
