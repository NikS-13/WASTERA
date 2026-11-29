@extends('guest_public.layouts.guest')

@section('title', 'Artikel dan Informasi')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('articles'))
    <x-public-page-sections page-key="articles" position="before" />
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Artikel dan Informasi</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-preview-section="article-content"><div class="container">
        <form class="education-filter" method="GET" action="{{ route('guest.articles') }}">
            <label class="sr-only" for="article-search">Cari artikel</label>
            <input id="article-search" name="q" type="search" value="{{ $searchQuery }}" placeholder="Cari judul, ringkasan, atau kategori...">
            <label class="sr-only" for="article-category">Filter kategori</label>
            <select id="article-category" name="category"><option value="">Semua kategori</option>@foreach ($categories as $category)<option value="{{ $category }}" @selected($selectedCategory === $category)>{{ $category }}</option>@endforeach</select>
            <button class="button button-primary" type="submit">Cari artikel</button>
        </form>
        @if ($articles->isEmpty())
            <div class="education-empty" data-public-preview-section="empty-state"><span aria-hidden="true">▤</span><h2>{{ $pageContent['empty-state']['title'] }}</h2><p>{{ $pageContent['empty-state']['description'] }}</p><a class="button button-secondary" href="{{ route('guest.education') }}">{{ $pageContent['empty-state']['link_label'] }}</a></div>
        @else
            <div class="education-empty" data-public-preview-section="empty-state" hidden><span aria-hidden="true">▤</span><h2>{{ $pageContent['empty-state']['title'] }}</h2><p>{{ $pageContent['empty-state']['description'] }}</p><a class="button button-secondary" href="{{ route('guest.education') }}">{{ $pageContent['empty-state']['link_label'] }}</a></div>
            <div class="education-article-grid">
                @foreach ($articles as $article)
                    <article class="education-article-card" data-public-content-id="{{ $article->id }}">
                        <a class="education-article-image" href="{{ route('guest.articles.show', $article->slug) }}" aria-label="Baca {{ $article->title }}">
                            <span class="education-article-image-placeholder" aria-hidden="true">W</span>
                            @if ($article->thumbnail_url)<img src="{{ $article->thumbnail_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" data-public-thumbnail>@endif
                        </a>
                        <div class="education-article-copy"><div class="education-article-meta"><span class="category-pill pill-green">{{ $article->category }}</span><time datetime="{{ $article->published_at?->toDateString() }}">{{ $article->published_at?->translatedFormat('d F Y') ?? 'Tanggal publikasi belum dicantumkan' }}</time></div><h2><a href="{{ route('guest.articles.show', $article->slug) }}">{{ $article->title }}</a></h2><p>{{ $article->summary }}</p><a class="link-arrow" href="{{ route('guest.articles.show', $article->slug) }}">Baca artikel <span>→</span></a></div>
                    </article>
                @endforeach
            </div>
            <div class="education-pagination">{{ $articles->links() }}</div>
        @endif
    </div></section>
    <x-public-page-sections page-key="articles" position="after" />
@endsection
