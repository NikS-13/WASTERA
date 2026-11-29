<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\PublicContent;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $baseUrl = 'https://wastera.web.id';
        $staticPaths = [
            '/',
            '/pengangkutan-limbah',
            '/rekapitulasi-tonase',
            '/alur-sistem',
            '/informasi-limbah',
            '/kontak',
            '/digitalisasi-edukasi',
            '/edukasi-limbah',
            '/klasifikasi-limbah',
            '/panduan-pengelolaan',
            '/kamus-limbah',
            '/regulasi-limbah',
            '/simulasi-tonase',
            '/kuis-limbah',
            '/video-edukasi',
            '/artikel-informasi',
            '/panduan-penggunaan',
        ];

        $articles = PublicContent::query()
            ->published()
            ->where('type', 'article')
            ->orderByDesc('published_at')
            ->get(['slug', 'published_at', 'updated_at']);

        return response()
            ->view('guest_public.pages.sitemap', [
                'baseUrl' => $baseUrl,
                'staticPaths' => $staticPaths,
                'articles' => $articles,
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
