<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weighing_records', function (Blueprint $table): void {
            $table->dateTime('tare_verified_at')->nullable();
            $table->foreignId('tare_verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('gross_verified_at')->nullable();
            $table->foreignId('gross_verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('tare_corrected_at')->nullable();
            $table->foreignId('tare_corrected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('gross_corrected_at')->nullable();
            $table->foreignId('gross_corrected_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::create('weighing_result_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('weighing_record_id')->constrained()->restrictOnDelete();
            $table->string('stage', 12);
            $table->unsignedSmallInteger('version');
            $table->string('snapshot', 64);
            $table->string('storage_path', 512)->unique();
            $table->string('fingerprint', 64);
            $table->string('pdf_sha256', 64);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('generated_at');
            $table->timestamps();
            $table->unique(['weighing_record_id', 'stage', 'version'], 'weigh_result_doc_version_unique');
            $table->unique(['weighing_record_id', 'stage', 'fingerprint'], 'weigh_result_doc_fingerprint_unique');
            $table->index(['transport_transaction_id', 'stage', 'version'], 'weigh_result_doc_tx_stage_version_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('weighing_result_documents') && DB::table('weighing_result_documents')->exists()) {
            throw new RuntimeException('Weighing document history exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::dropIfExists('weighing_result_documents');

        Schema::table('weighing_records', function (Blueprint $table): void {
            $table->dropForeign(['tare_verified_by']);
            $table->dropForeign(['gross_verified_by']);
            $table->dropForeign(['tare_corrected_by']);
            $table->dropForeign(['gross_corrected_by']);
            $table->dropColumn([
                'tare_verified_at',
                'tare_verified_by',
                'gross_verified_at',
                'gross_verified_by',
                'tare_corrected_at',
                'tare_corrected_by',
                'gross_corrected_at',
                'gross_corrected_by',
            ]);
        });
    }
};
