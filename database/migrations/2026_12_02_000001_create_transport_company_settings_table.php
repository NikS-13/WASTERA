<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_company_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('origin_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->timestamps();
        });

        DB::table('transport_company_settings')->insert([
            'id' => 1,
            'origin_company_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_company_settings');
    }
};
