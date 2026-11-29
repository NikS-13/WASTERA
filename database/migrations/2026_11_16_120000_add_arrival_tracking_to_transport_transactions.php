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
            $table->dateTime('arrived_at')->nullable();
            $table->foreignId('arrived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('arrival_delay_minutes')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('transport_transactions')->whereNotNull('arrived_at')->exists()) {
            throw new RuntimeException('Arrival tracking data exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->dropForeign(['arrived_by']);
            $table->dropColumn(['arrived_at', 'arrived_by', 'arrival_delay_minutes']);
        });
    }
};
