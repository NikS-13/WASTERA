@extends('guest_public.layouts.guest')

@section('title', $article->title)

@section('content')
    <section class="page-hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span><a href="{{ route('guest.articles') }}">Artikel dan Informasi</a><span>/</span> {{ $article->category }}</div>
        <div class="article-detail-heading"><span class="category-pill pill-green">{{ $article->category }}</span><h1>{{ $article->title }}</h1><p>{{ $article->summary }}</p><time datetime="{{ $article->published_at?->toDateString() }}">{{ $article->published_at?->translatedFormat('d F Y') ?? 'Tanggal publikasi belum dicantumkan' }}</time></div>
    </div></section>
    <section class="section"><div class="container article-detail-layout">
        <article class="article-detail-body">
            @if ($article->thumbnail_url)<img class="article-detail-image" src="{{ $article->thumbnail_url }}" alt="" referrerpolicy="no-referrer" data-public-thumbnail>@endif
            <div class="article-body-text">{{ $article->body }}</div>
            <div class="education-disclaimer">Informasi ini bersifat edukatif dan tidak menggantikan nasihat teknis atau hukum. Periksa sumber resmi untuk persyaratan terkini.</div>
            <a class="button button-secondary" href="{{ route('guest.articles') }}">← Kembali ke artikel</a>
        </article>
        @if ($relatedArticles->isNotEmpty())
            <aside class="related-articles"><span class="section-kicker">BACA JUGA</span><h2>Artikel terkait</h2>
                @foreach ($relatedArticles as $related)
                    <a href="{{ route('guest.articles.show', $related->slug) }}"><span>{{ $related->category }}</span><strong>{{ $related->title }}</strong></a>
                @endforeach
            </aside>
        @endif
    </div></section>
@endsection
