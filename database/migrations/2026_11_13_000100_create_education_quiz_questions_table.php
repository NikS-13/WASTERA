<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->text('question');
            $table->text('option_a');
            $table->text('option_b');
            $table->text('option_c');
            $table->string('correct_option', 1);
            $table->text('explanation');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['is_published', 'sort_order']);
        });

        $now = now();
        DB::table('education_quiz_questions')->insert([
            [
                'question' => 'Bagaimana memastikan suatu limbah termasuk B3?',
                'option_a' => 'Cukup melihat warna limbah',
                'option_b' => 'Merujuk ketentuan, sumber, karakteristik, dan hasil identifikasi yang sesuai',
                'option_c' => 'Semua limbah dari industri pasti B3',
                'correct_option' => 'b',
                'explanation' => 'Klasifikasi ditentukan berdasarkan aturan, sumber, karakteristik, dan bukti yang sesuai; jangan menilai hanya dari nama atau rupa limbah.',
                'sort_order' => 1,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'Apa fungsi simbol bahaya pada kemasan limbah?',
                'option_a' => 'Memberi peringatan mengenai bahaya yang relevan',
                'option_b' => 'Membuktikan isi kemasan aman tanpa pemeriksaan',
                'option_c' => 'Menggantikan seluruh dokumen pengelolaan',
                'correct_option' => 'a',
                'explanation' => 'Simbol dan label memberi informasi bahaya sesuai ketentuan. Simbol tidak menggantikan identifikasi atau dokumen keselamatan.',
                'sort_order' => 2,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'Apakah semua sludge WWT atau fly ash otomatis memiliki kategori yang sama?',
                'option_a' => 'Ya, kategorinya selalu sama di semua proses',
                'option_b' => 'Ya, jika berasal dari kegiatan industri',
                'option_c' => 'Tidak, perlu identifikasi berdasarkan sumber dan karakteristik',
                'correct_option' => 'c',
                'explanation' => 'Nama seperti sludge atau fly ash tidak cukup untuk menyimpulkan kategorinya. Sumber proses dan karakteristik limbah harus diperiksa.',
                'sort_order' => 3,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'Mengapa limbah perlu dipilah sebelum dikelola?',
                'option_a' => 'Agar semua jenis limbah dapat dicampur',
                'option_b' => 'Untuk menjaga keterpisahan dan mendukung pengelolaan yang sesuai',
                'option_c' => 'Agar tidak perlu dicatat',
                'correct_option' => 'b',
                'explanation' => 'Pemilahan mengurangi risiko tercampurnya limbah dan mendukung langkah pengelolaan yang tepat sesuai klasifikasinya.',
                'sort_order' => 4,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'Apa langkah yang tepat sebelum menangani limbah yang belum dikenal?',
                'option_a' => 'Hentikan penanganan langsung, cari informasi, dan ikuti prosedur serta arahan yang kompeten',
                'option_b' => 'Mencampurnya dengan limbah lain untuk melihat reaksinya',
                'option_c' => 'Membuka wadah tanpa alat pelindung',
                'correct_option' => 'a',
                'explanation' => 'Gunakan prosedur keselamatan kerja yang berlaku, pelatihan, dan alat pelindung yang sesuai penilaian bahaya.',
                'sort_order' => 5,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('education_quiz_questions');
    }
};
