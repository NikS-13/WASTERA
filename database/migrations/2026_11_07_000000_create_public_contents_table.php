<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('title', 180);
            $table->string('slug')->unique();
            $table->string('category', 80);
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->text('youtube_url')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->string('duration', 20)->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_contents');
    }
};
