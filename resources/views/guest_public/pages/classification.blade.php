@extends('guest_public.layouts.guest')

@section('title', 'Klasifikasi dan Simbol Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span><a href="{{ route('guest.education') }}">Edukasi Limbah</a><span>/</span> Klasifikasi</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <div data-public-content-collection="classification">
    <section class="section" data-public-preview-section="hazards"><div class="container">
        <div class="section-heading"><div><div class="section-kicker">{{ $pageContent['hazards']['eyebrow'] }}</div><h2>{{ $pageContent['hazards']['headline_before'] }}<br><em>{{ $pageContent['hazards']['headline_emphasis'] }}</em></h2></div><p>{{ $pageContent['hazards']['description'] }}</p></div>
        <div class="hazard-grid" data-public-content-list="classification-hazards">
            @foreach ($materials->where('category', 'KARAKTERISTIK') as $material)
                <article class="hazard-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><span class="hazard-mark" aria-hidden="true">!</span><span class="category-pill pill-amber">{{ $material->category }}</span><h3>{{ $material->title }}</h3><p>{{ $material->summary }}</p></article>
            @endforeach
        </div>
        <p class="education-disclaimer">{{ $pageContent['hazards']['disclaimer'] }}</p>
    </div></section>
    <section class="section section-soft" data-public-preview-section="industry"><div class="container">
        <div class="section-heading"><div><div class="section-kicker">{{ $pageContent['industry']['eyebrow'] }}</div><h2>{{ $pageContent['industry']['headline_before'] }}<br><em>{{ $pageContent['industry']['headline_emphasis'] }}</em></h2></div><p>{{ $pageContent['industry']['description'] }}</p></div>
        <div class="education-card-grid" data-public-content-list="classification-industry">
            @foreach ($materials->where('category', 'CONTOH INDUSTRI') as $material)
                <article class="education-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><span class="category-pill pill-amber">{{ $material->category }}</span><h3>{{ $material->title }}</h3><p>{{ $material->summary }}</p><p class="public-content-body">{{ $material->body }}</p></article>
            @endforeach
        </div>
        <div class="education-inline-links"><a class="button button-primary" href="{{ route('guest.regulations') }}">Lihat rujukan regulasi</a><a class="button button-secondary" href="{{ route('guest.glossary') }}">Buka kamus limbah</a></div>
    </div></section>
    @php($additionalMaterials = $materials->reject(fn ($material) => in_array($material->category, ['KARAKTERISTIK', 'CONTOH INDUSTRI'], true)))
    @if ($additionalMaterials->isNotEmpty())
        <section class="section" data-public-content-collection="classification-extra"><div class="container">
            <div class="section-heading"><div><div class="section-kicker">MATERI TAMBAHAN</div><h2>Klasifikasi lainnya</h2></div></div>
            <div class="education-card-grid" data-public-content-list="classification-extra">
                @foreach ($additionalMaterials as $material)
                    <article class="education-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><span class="category-pill pill-amber">{{ $material->category }}</span><h3>{{ $material->title }}</h3><p>{{ $material->summary }}</p><p class="public-content-body">{{ $material->body }}</p></article>
                @endforeach
            </div>
        </div></section>
    @endif
    </div>
@endsection
