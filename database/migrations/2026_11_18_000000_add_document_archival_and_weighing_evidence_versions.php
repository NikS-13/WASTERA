<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_documents', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('weighing_evidence_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weighing_record_id')->constrained()->restrictOnDelete();
            $table->string('stage', 12);
            $table->unsignedSmallInteger('version');
            $table->string('original_name', 255);
            $table->string('storage_path', 512)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['weighing_record_id', 'stage', 'version'], 'weigh_evidence_version_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('weighing_evidence_versions')->exists()
            || DB::table('transport_documents')->whereNotNull('archived_at')->exists()) {
            throw new RuntimeException('Document history exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::dropIfExists('weighing_evidence_versions');

        Schema::table('transport_documents', function (Blueprint $table): void {
            $table->dropForeign(['archived_by']);
            $table->dropColumn(['archived_at', 'archived_by']);
        });
    }
};
