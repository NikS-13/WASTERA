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
            $table->foreignId('weighed_vehicle_id')->nullable()->constrained('vehicles')->restrictOnDelete();
            $table->dateTime('tare_weighed_at')->nullable();
            $table->dateTime('gross_weighed_at')->nullable();
            $table->string('tare_ticket_reference', 100)->nullable();
            $table->string('gross_ticket_reference', 100)->nullable();
            $table->string('tare_evidence_path', 512)->nullable()->unique();
            $table->string('gross_evidence_path', 512)->nullable()->unique();
            $table->foreignId('tare_weighed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('gross_weighed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('gross_weight', 14, 3)->nullable()->change();
            $table->decimal('net_weight', 14, 3)->nullable()->change();
        });

        DB::table('weighing_records')
            ->whereNull('weighed_vehicle_id')
            ->orderBy('id')
            ->chunkById(500, function ($records): void {
                foreach ($records as $record) {
                    $vehicleId = DB::table('transport_transactions')
                        ->where('id', $record->transport_transaction_id)
                        ->value('vehicle_id');

                    if ($vehicleId !== null) {
                        DB::table('weighing_records')
                            ->where('id', $record->id)
                            ->update(['weighed_vehicle_id' => $vehicleId]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (DB::table('weighing_records')->whereNotNull('tare_weighed_at')->exists()
            || DB::table('weighing_records')->whereNotNull('gross_weighed_at')->exists()) {
            throw new RuntimeException('Two-stage weighing history exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::table('weighing_records', function (Blueprint $table): void {
            $table->dropForeign(['weighed_vehicle_id']);
            $table->dropForeign(['tare_weighed_by']);
            $table->dropForeign(['gross_weighed_by']);
            $table->dropUnique(['tare_evidence_path']);
            $table->dropUnique(['gross_evidence_path']);
            $table->dropColumn([
                'weighed_vehicle_id',
                'tare_weighed_at',
                'gross_weighed_at',
                'tare_ticket_reference',
                'gross_ticket_reference',
                'tare_evidence_path',
                'gross_evidence_path',
                'tare_weighed_by',
                'gross_weighed_by',
            ]);
            $table->decimal('gross_weight', 14, 3)->nullable(false)->change();
            $table->decimal('net_weight', 14, 3)->nullable(false)->change();
        });
    }
};
