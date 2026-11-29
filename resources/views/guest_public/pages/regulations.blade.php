@extends('guest_public.layouts.guest')

@section('title', 'Informasi Regulasi')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span><a href="{{ route('guest.education') }}">Edukasi Limbah</a><span>/</span> Regulasi</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-content-collection="regulation"><div class="container">
        <div class="education-card-grid" data-public-content-list="regulation">
            @foreach ($materials as $material)
                <article class="education-card regulation-card" data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}">
                    <span class="category-pill pill-green">{{ $material->category }}</span>
                    <h2>{{ $material->title }}</h2>
                    <p class="regulation-subtitle">{{ $material->summary }}</p>
                    <p>{{ $material->body }}</p>
                    @if ($material->youtube_url)<a class="button button-primary" href="{{ $material->youtube_url }}" target="_blank" rel="noopener noreferrer">Buka sumber resmi <span class="pixel-action-marker" aria-hidden="true"></span></a>@endif
                </article>
            @endforeach
        </div>
        <div class="education-disclaimer" data-public-preview-section="disclaimer">{{ $pageContent['disclaimer']['body'] }}</div>
    </div></section>
@endsection
