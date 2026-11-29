<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tonnage_simulator_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('page_heading', 180);
            $table->text('page_description');
            $table->string('form_heading', 180);
            $table->string('gross_label', 80);
            $table->string('gross_help', 255);
            $table->string('tare_label', 80);
            $table->string('tare_help', 255);
            $table->string('submit_label', 80);
            $table->string('result_label', 80);
            $table->string('result_prompt', 255);
            $table->text('example');
            $table->text('disclaimer');
            $table->timestamps();
        });

        $now = now();
        DB::table('tonnage_simulator_settings')->insert([
            'id' => 1,
            'page_heading' => 'Hitung berat Netto, langkah demi langkah.',
            'page_description' => 'Masukkan contoh berat Bruto dan Tara untuk melihat hasil pengurangan. Nilai ini tidak dikirim atau disimpan.',
            'form_heading' => 'Simulasi berat bersih',
            'gross_label' => 'Berat Bruto (kg)',
            'gross_help' => 'Berat kendaraan beserta muatan setelah pemuatan.',
            'tare_label' => 'Berat Tara (kg)',
            'tare_help' => 'Berat kendaraan kosong sebelum pemuatan.',
            'submit_label' => 'Hitung Netto',
            'result_label' => 'HASIL SIMULASI',
            'result_prompt' => 'Masukkan angka untuk menghitung.',
            'example' => 'Contoh: Bruto 18.000 kg − Tara 8.000 kg = Netto 10.000 kg (10 ton).',
            'disclaimer' => 'Simulasi ini hanya untuk edukasi. Bukan pengganti alat timbang, bukti timbang, pencatatan resmi, maupun verifikasi transaksi dalam ERP WASTERA.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tonnage_simulator_settings');
    }
};
