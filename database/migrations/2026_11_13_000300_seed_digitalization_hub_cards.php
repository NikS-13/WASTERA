<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $cards = [
            [
                'type' => 'digitalization',
                'title' => 'Kenali Limbah',
                'slug' => 'education',
                'category' => 'MATERI 01',
                'summary' => 'Perbedaan B3 dan Non-B3, serta alasan pengelolaan yang tepat itu penting.',
                'body' => 'Buka materi',
                'link_url' => route('guest.education'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Klasifikasi',
                'slug' => 'classification',
                'category' => 'MATERI 02',
                'summary' => 'Kenali karakteristik dan simbol; jangan menebak kategori limbah.',
                'body' => 'Jelajahi materi',
                'link_url' => route('guest.classification'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Video Edukasi',
                'slug' => 'videos',
                'category' => 'MATERI 03',
                'summary' => 'Belajar lewat video pilihan yang telah diterbitkan untuk publik.',
                'body' => 'Lihat video',
                'link_url' => route('guest.videos'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Panduan Pengelolaan',
                'slug' => 'management-guide',
                'category' => 'MATERI 04',
                'summary' => 'Gambaran tahapan pengelolaan dari identifikasi hingga pencatatan.',
                'body' => 'Lihat panduan',
                'link_url' => route('guest.management-guide'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Kamus Istilah',
                'slug' => 'glossary',
                'category' => 'MATERI 05',
                'summary' => 'Cari arti Tara, Bruto, Netto, Tonase, TPS, dan istilah lainnya.',
                'body' => 'Cari istilah',
                'link_url' => route('guest.glossary'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Simulasi Tonase',
                'slug' => 'tonnage-simulator',
                'category' => 'MATERI 06',
                'summary' => 'Coba hitung Netto dari angka contoh, bukan catatan timbang resmi.',
                'body' => 'Coba simulasi',
                'link_url' => route('guest.tonnage-simulator'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Kuis Edukasi',
                'slug' => 'quiz',
                'category' => 'MATERI 07',
                'summary' => 'Jawab pertanyaan dan pelajari pembahasan secara langsung.',
                'body' => 'Mulai kuis',
                'link_url' => route('guest.quiz'),
            ],
            [
                'type' => 'digitalization',
                'title' => 'Regulasi',
                'slug' => 'regulations',
                'category' => 'MATERI 08',
                'summary' => 'Temukan sumber resmi dan periksa status peraturan terkini.',
                'body' => 'Periksa sumber',
                'link_url' => route('guest.regulations'),
            ],
        ];
        $publishedAt = now();

        foreach ($cards as $index => $card) {
            $timestamp = $publishedAt->copy()->subSeconds($index);
            $cards[$index] = [
                ...$card,
                'is_published' => true,
                'published_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        $existingSlugs = DB::table('public_contents')
            ->whereIn('slug', array_column($cards, 'slug'))
            ->pluck('slug')
            ->all();
        $cardsToInsert = array_values(array_filter(
            $cards,
            static fn (array $card): bool => ! \in_array($card['slug'], $existingSlugs, true),
        ));

        if ($cardsToInsert !== []) {
            DB::table('public_contents')->insert($cardsToInsert);
        }
    }

    public function down(): void
    {
    }
};
