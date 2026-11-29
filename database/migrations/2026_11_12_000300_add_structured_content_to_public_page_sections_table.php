<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_page_sections', function (Blueprint $table): void {
            $table->string('section_key', 64)->nullable()->after('page_key');
            $table->json('content')->nullable()->after('body');
            $table->unique(['page_key', 'section_key']);
        });
    }

    public function down(): void
    {
        Schema::table('public_page_sections', function (Blueprint $table): void {
            $table->dropUnique(['page_key', 'section_key']);
            $table->dropColumn(['section_key', 'content']);
        });
    }
};
