<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->string('iml_number', 100)->nullable();
            $table->dateTime('iml_recorded_at')->nullable();
            $table->foreignId('iml_recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('loading_completed_at')->nullable();
            $table->foreignId('loading_completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $hasRecordedProgress = DB::table('transport_transactions')
            ->whereNotNull('iml_number')
            ->orWhereNotNull('iml_recorded_at')
            ->orWhereNotNull('iml_recorded_by')
            ->orWhereNotNull('loading_completed_at')
            ->orWhereNotNull('loading_completed_by')
            ->orWhereNotNull('completed_at')
            ->orWhereNotNull('completed_by')
            ->exists();

        if ($hasRecordedProgress) {
            throw new RuntimeException('Transport progress data exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->dropForeign(['iml_recorded_by']);
            $table->dropForeign(['loading_completed_by']);
            $table->dropForeign(['completed_by']);
            $table->dropColumn([
                'iml_number',
                'iml_recorded_at',
                'iml_recorded_by',
                'loading_completed_at',
                'loading_completed_by',
                'completed_at',
                'completed_by',
            ]);
        });
    }
};
