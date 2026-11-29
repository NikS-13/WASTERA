<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $type
 * @property string $title
 * @property string $slug
 * @property string|null $youtube_url
 * @property bool $is_published
 * @property \Illuminate\Support\Carbon|null $published_at
 */
class PublicContent extends Model
{
    public const TYPES = [
        'article',
        'digitalization',
        'video',
        'education',
        'classification',
        'glossary',
        'guide',
        'regulation',
    ];

    protected $fillable = [
        'type',
        'title',
        'slug',
        'category',
        'summary',
        'body',
        'youtube_url',
        'link_url',
        'thumbnail_url',
        'duration',
        'sort_order',
        'is_published',
        'published_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('is_published', true)
            ->where(function (Builder $query): void {
                $query->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    public function youtubeVideoId(): ?string
    {
        if (! \is_string($this->youtube_url) || $this->youtube_url === '') {
            return null;
        }

        $parts = parse_url($this->youtube_url);
        if (! \is_array($parts)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $videoId = null;

        if ($host === 'youtu.be') {
            $videoId = trim($parts['path'] ?? '', '/');
        } elseif (\in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $videoId = $query['v'] ?? null;

            if ($videoId === null && preg_match('~^/(?:embed|shorts)/([^/]+)~', $parts['path'] ?? '', $matches) === 1) {
                $videoId = $matches[1];
            }
        }

        return \is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1
            ? $videoId
            : null;
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'article' => 'Artikel dan informasi',
            'digitalization' => 'Kartu Digitalisasi & Edukasi',
            'video' => 'Video edukasi',
            'education' => 'Materi edukasi',
            'classification' => 'Klasifikasi limbah',
            'glossary' => 'Kamus istilah',
            'guide' => 'Panduan pengelolaan',
            'regulation' => 'Informasi regulasi',
            default => 'Konten publik',
        };
    }
}
