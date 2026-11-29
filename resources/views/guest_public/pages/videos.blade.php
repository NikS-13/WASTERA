@extends('guest_public.layouts.guest')

@section('title', 'Video Edukasi Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Video Edukasi</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-content-collection="video"><div class="container">
        <form class="education-filter" method="GET" action="{{ route('guest.videos') }}">
            <label class="sr-only" for="video-search">Cari video</label>
            <input id="video-search" name="q" type="search" value="{{ $searchQuery }}" placeholder="{{ $pageContent['filter']['search_placeholder'] }}">
            <label class="sr-only" for="video-category">{{ $pageContent['filter']['category_label'] }}</label>
            <select id="video-category" name="category"><option value="">Semua kategori</option>@foreach ($categories as $category)<option value="{{ $category }}" @selected($selectedCategory === $category)>{{ $category }}</option>@endforeach</select>
            <button class="button button-primary" type="submit">{{ $pageContent['filter']['search_button'] }}</button>
        </form>
        <div class="education-video-player" data-video-player hidden>
            <div class="video-player-frame" data-video-frame></div>
            <div class="video-player-info"><div><span class="section-kicker">SEDANG DIPUTAR</span><h2 data-video-title></h2></div><button class="button button-secondary" type="button" data-close-video>Tutup video</button></div>
            <p class="video-player-fallback" data-video-fallback></p>
            <div class="video-recommendations"><strong>Video terkait</strong><span data-video-related></span></div>
        </div>
        @if ($videos->isEmpty())
            <div class="education-empty" data-video-empty><span class="pixel-play-icon" aria-hidden="true"></span><h2>{{ $pageContent['empty-state']['title'] }}</h2><p>{{ $pageContent['empty-state']['description'] }}</p><a class="button button-secondary" href="{{ route('guest.education') }}">{{ $pageContent['empty-state']['button_label'] }}</a></div>
        @endif
        <div class="education-video-grid" data-public-content-list="video" @if ($videos->isEmpty()) hidden @endif>
            @foreach ($videos as $video)
                @php($videoId = $video->youtubeVideoId())
                <article class="education-video-card" data-video-card data-video-category="{{ $video->category }}" data-public-content-id="{{ $video->id }}" data-public-content-sort-order="{{ $video->sort_order }}">
                    <div class="education-video-thumb">
                        @if ($video->thumbnail_url)
                            <img src="{{ $video->thumbnail_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" data-public-thumbnail>
                        @elseif ($videoId)
                            <img src="https://i.ytimg.com/vi/{{ $videoId }}/hqdefault.jpg" alt="" loading="lazy" referrerpolicy="no-referrer" data-public-thumbnail>
                        @else
                            <span class="video-thumb-placeholder pixel-play-icon" aria-hidden="true"></span>
                        @endif
                        @if ($videoId)
                            <button class="video-play-button" type="button" data-play-video="{{ $videoId }}" data-title="{{ $video->title }}" data-category="{{ $video->category }}" aria-label="Putar video {{ $video->title }}"><span class="pixel-play-icon" aria-hidden="true"></span></button>
                        @endif
                        @if ($video->duration)<span class="video-duration">{{ $video->duration }}</span>@endif
                    </div>
                    <div class="education-video-copy"><span class="category-pill pill-green">{{ $video->category }}</span><h2>{{ $video->title }}</h2><p>{{ $video->summary }}</p>
                        @if ($videoId)
                            <button class="link-arrow video-play-link" type="button" data-play-video="{{ $videoId }}" data-title="{{ $video->title }}" data-category="{{ $video->category }}">Putar video <span class="pixel-action-marker" aria-hidden="true"></span></button>
                        @else
                            <span class="education-invalid-video" role="status">Tautan video belum valid, pemutar tidak tersedia.</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if ($videos->isNotEmpty())
            <div class="education-pagination">{{ $videos->links() }}</div>
        @endif
    </div></section>
    <section class="section section-soft" data-public-preview-section="disclaimer"><div class="container"><div class="education-disclaimer">{{ $pageContent['disclaimer']['body'] }}</div></div></section>
@endsection
