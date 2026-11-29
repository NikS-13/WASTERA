<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_data_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 32)->index();
            $table->string('type', 16);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('proposed_data');
            $table->text('reason');
            $table->timestamp('submitted_at')->index();
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('processed_resource', 32)->nullable();
            $table->unsignedBigInteger('processed_record_id')->nullable();
            $table->timestamps();
            $table->index(['submitted_by', 'status']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('master_data_proposals');
    }
};
