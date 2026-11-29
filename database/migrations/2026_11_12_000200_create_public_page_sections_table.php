<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_page_sections', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key', 32);
            $table->string('title', 180);
            $table->text('body');
            $table->string('link_label', 80)->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->string('position', 16)->default('after');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['page_key', 'position', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_page_sections');
    }
};
