<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($staticPaths as $path)
    <url>
        <loc>{{ $baseUrl }}{{ $path }}</loc>
    </url>
@endforeach
@foreach ($articles as $article)
    @if (is_string($article->slug) && $article->slug !== '')
    <url>
        <loc>{{ $baseUrl }}/artikel-informasi/{{ rawurlencode($article->slug) }}</loc>
        @if ($article->published_at)
        <lastmod>{{ $article->published_at->timezone('UTC')->toDateString() }}</lastmod>
        @elseif ($article->updated_at)
        <lastmod>{{ $article->updated_at->timezone('UTC')->toDateString() }}</lastmod>
        @endif
    </url>
    @endif
@endforeach
</urlset>
