<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_contents', function (Blueprint $table): void {
            $table->unsignedSmallInteger('sort_order')->default(0)->after('duration');
        });

        $content = [
            [
                'type' => 'education',
                'title' => 'Limbah B3',
                'slug' => 'education-limbah-b3',
                'category' => 'B3',
                'summary' => 'Sisa usaha dan/atau kegiatan yang mengandung Bahan Berbahaya dan Beracun atau memiliki karakteristik yang diatur sebagai limbah B3.',
                'body' => 'Pelajari klasifikasi dan simbol',
                'link_url' => route('guest.classification'),
            ],
            [
                'type' => 'education',
                'title' => 'Limbah Non-B3',
                'slug' => 'education-limbah-non-b3',
                'category' => 'NON-B3',
                'summary' => 'Limbah yang tidak termasuk kategori B3. Pengurangan, pemanfaatan, penyimpanan, dan penanganannya tetap mengikuti ketentuan yang berlaku.',
                'body' => 'Lihat tahapan pengelolaan',
                'link_url' => route('guest.management-guide'),
            ],
            [
                'type' => 'education',
                'title' => 'Kenali sumbernya',
                'slug' => 'education-prinsip-sumber',
                'category' => 'PRINSIP',
                'summary' => 'Catat proses yang menghasilkan limbah dan informasi pendukungnya.',
                'body' => '',
            ],
            [
                'type' => 'education',
                'title' => 'Pisahkan dengan benar',
                'slug' => 'education-prinsip-pemilahan',
                'category' => 'PRINSIP',
                'summary' => 'Jangan mencampur limbah berbeda sebelum klasifikasi dipastikan.',
                'body' => '',
            ],
            [
                'type' => 'education',
                'title' => 'Rujuk ketentuan',
                'slug' => 'education-prinsip-ketentuan',
                'category' => 'PRINSIP',
                'summary' => 'Gunakan regulasi terbaru dan arahan tenaga kompeten.',
                'body' => '',
            ],
            [
                'type' => 'classification',
                'title' => 'Mudah menyala',
                'slug' => 'classification-mudah-menyala',
                'category' => 'KARAKTERISTIK',
                'summary' => 'Memiliki sifat yang dapat memicu atau memperbesar kebakaran pada kondisi tertentu.',
                'body' => '',
            ],
            [
                'type' => 'classification',
                'title' => 'Beracun',
                'slug' => 'classification-beracun',
                'category' => 'KARAKTERISTIK',
                'summary' => 'Paparan melalui jalur tertentu dapat menimbulkan dampak berbahaya bagi kesehatan.',
                'body' => '',
            ],
            [
                'type' => 'classification',
                'title' => 'Korosif atau reaktif',
                'slug' => 'classification-korosif-reaktif',
                'category' => 'KARAKTERISTIK',
                'summary' => 'Dapat merusak bahan atau bereaksi berbahaya; penilaian harus mengikuti karakteristik yang berlaku.',
                'body' => '',
            ],
            [
                'type' => 'classification',
                'title' => 'Sludge dari WWT',
                'slug' => 'classification-sludge-wwt',
                'category' => 'CONTOH INDUSTRI',
                'summary' => 'Lumpur dari pengolahan air limbah dapat memiliki karakteristik berbeda bergantung pada sumber air limbah, bahan kimia proses, dan hasil pengujiannya.',
                'body' => 'Jangan menganggap semua sludge WWT otomatis B3 atau otomatis Non-B3. Periksa sumber, proses, dan persyaratan klasifikasi yang berlaku.',
            ],
            [
                'type' => 'classification',
                'title' => 'Fly ash',
                'slug' => 'classification-fly-ash',
                'category' => 'CONTOH INDUSTRI',
                'summary' => 'Abu terbang dari pembakaran dapat berbeda komposisi sesuai bahan bakar dan proses pembakaran.',
                'body' => 'Jangan menggeneralisasi semua fly ash ke satu kategori. Penetapan harus mengikuti ketentuan dan bukti karakteristik yang relevan.',
            ],
            [
                'type' => 'guide',
                'title' => 'Identifikasi dan pilah',
                'slug' => 'guide-identifikasi-pilah',
                'category' => '01',
                'summary' => 'Kenali sumber dan karakteristik limbah. Pisahkan aliran limbah agar tidak tercampur, lalu pastikan klasifikasi melalui prosedur dan pihak yang kompeten.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Kemas dengan sesuai',
                'slug' => 'guide-kemas-sesuai',
                'category' => '02',
                'summary' => 'Pilih wadah yang kompatibel, tertutup, dan tidak mudah rusak atau bocor. Ikuti aturan penandaan dan kompatibilitas bahan.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Simpan sementara dengan aman',
                'slug' => 'guide-simpan-aman',
                'category' => '03',
                'summary' => 'Kelola penyimpanan sesuai persyaratan yang berlaku, termasuk kondisi tempat, pemisahan, batas waktu, dan pencatatan.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Siapkan dokumen pengangkutan',
                'slug' => 'guide-dokumen-pengangkutan',
                'category' => '04',
                'summary' => 'Pastikan informasi dan dokumen yang diwajibkan sesuai jenis limbah serta aturan saat pengangkutan. Kebutuhan dokumen tidak disamaratakan.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Gunakan pengangkut yang berwenang',
                'slug' => 'guide-pengangkut-berwenang',
                'category' => '05',
                'summary' => 'Pastikan pihak dan sarana pengangkutan memenuhi ketentuan dan persetujuan yang berlaku untuk jenis limbah tersebut.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Serahkan kepada pengelola sesuai ketentuan',
                'slug' => 'guide-serah-terima',
                'category' => '06',
                'summary' => 'Verifikasi tujuan dan pihak penerima yang berwenang. Simpan bukti serah terima sesuai aturan dan prosedur organisasi.',
                'body' => '',
            ],
            [
                'type' => 'guide',
                'title' => 'Catat dan dokumentasikan',
                'slug' => 'guide-catatan-dokumentasi',
                'category' => '07',
                'summary' => 'Rekam informasi yang relevan, termasuk berat, waktu, dokumen, dan bukti pendukung. Pastikan catatan dapat ditelusuri.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'B3',
                'slug' => 'glossary-b3',
                'category' => 'ISTILAH',
                'summary' => 'Bahan Berbahaya dan Beracun. Klasifikasi limbah harus mengikuti ketentuan yang berlaku dan penilaian yang sesuai.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Non-B3',
                'slug' => 'glossary-non-b3',
                'category' => 'ISTILAH',
                'summary' => 'Limbah yang tidak termasuk kategori B3 menurut ketentuan yang berlaku.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Manifest',
                'slug' => 'glossary-manifest',
                'category' => 'ISTILAH',
                'summary' => 'Dokumen atau catatan pengelolaan/pengangkutan limbah yang dipersyaratkan sesuai aturan. Bentuk, penggunaan, dan istilah dapat mengikuti sistem regulasi yang berlaku.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Sludge',
                'slug' => 'glossary-sludge',
                'category' => 'ISTILAH',
                'summary' => 'Lumpur yang terbentuk dari suatu proses, misalnya pengolahan air limbah. Klasifikasinya bergantung pada sumber, proses, dan karakteristiknya.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Fly ash',
                'slug' => 'glossary-fly-ash',
                'category' => 'ISTILAH',
                'summary' => 'Partikel abu halus dari proses pembakaran. Sifat dan kategori pengelolaannya tidak dapat disimpulkan hanya dari namanya.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Bruto',
                'slug' => 'glossary-bruto',
                'category' => 'ISTILAH',
                'summary' => 'Berat kendaraan beserta muatan pada penimbangan setelah pemuatan, sesuai alur timbang WASTERA.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Tara',
                'slug' => 'glossary-tara',
                'category' => 'ISTILAH',
                'summary' => 'Berat kendaraan kosong sebelum pemuatan limbah, sesuai alur timbang WASTERA.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'Netto',
                'slug' => 'glossary-netto',
                'category' => 'ISTILAH',
                'summary' => 'Berat bersih muatan yang dihitung dari Bruto dikurangi Tara. Contoh: 18.000 kg − 8.000 kg = 10.000 kg.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'WWT',
                'slug' => 'glossary-wwt',
                'category' => 'ISTILAH',
                'summary' => 'Wastewater Treatment, yaitu proses atau fasilitas pengolahan air limbah. Istilah lokal dan cakupan proses dapat berbeda.',
                'body' => '',
            ],
            [
                'type' => 'glossary',
                'title' => 'TPS Limbah B3',
                'slug' => 'glossary-tps-limbah-b3',
                'category' => 'ISTILAH',
                'summary' => 'Tempat Penyimpanan Sementara untuk limbah B3 yang persyaratan pengelolaannya mengikuti aturan dan persetujuan yang berlaku.',
                'body' => '',
            ],
            [
                'type' => 'regulation',
                'title' => 'PP Nomor 22 Tahun 2021',
                'slug' => 'regulation-pp-22-2021',
                'category' => 'PERATURAN PEMERINTAH',
                'summary' => 'Penyelenggaraan Perlindungan dan Pengelolaan Lingkungan Hidup.',
                'body' => 'Peraturan ini memuat ketentuan perlindungan dan pengelolaan lingkungan hidup, termasuk pengelolaan limbah B3 dan limbah Non-B3. Halaman BPK juga mencatat bahwa PP ini mencabut PP Nomor 101 Tahun 2014 tentang Pengelolaan Limbah Bahan Berbahaya dan Beracun.',
                'youtube_url' => 'https://peraturan.bpk.go.id/Details/161852/pp-no-22-tahun-2021',
            ],
        ];

        $now = now();
        $existingSlugs = DB::table('public_contents')
            ->whereIn('slug', array_column($content, 'slug'))
            ->pluck('slug')
            ->all();
        $records = [];

        foreach ($content as $index => $item) {
            if (in_array($item['slug'], $existingSlugs, true)) {
                continue;
            }

            $timestamp = $now->copy()->subSeconds($index);
            $records[] = [
                'type' => $item['type'],
                'title' => $item['title'],
                'slug' => $item['slug'],
                'category' => $item['category'],
                'summary' => $item['summary'],
                'body' => $item['body'] ?? null,
                'youtube_url' => $item['youtube_url'] ?? null,
                'link_url' => $item['link_url'] ?? null,
                'thumbnail_url' => $item['thumbnail_url'] ?? null,
                'duration' => $item['duration'] ?? null,
                'sort_order' => $index + 1,
                'is_published' => true,
                'published_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($records !== []) {
            DB::table('public_contents')->insert($records);
        }
    }

    public function down(): void
    {
        Schema::table('public_contents', function (Blueprint $table): void {
            $table->dropColumn('sort_order');
        });
    }
};
