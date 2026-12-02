<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('locations') && ! Schema::hasColumn('locations', 'warehouse_id')) {
            Schema::table('locations', function (Blueprint $table): void {
                $table->foreignId('warehouse_id')
                    ->nullable()
                    ->after('company_id')
                    ->constrained('warehouses')
                    ->restrictOnDelete();
            });
        }

        Schema::dropIfExists('transport_company_settings');
    }

    public function down(): void
    {
        if (Schema::hasTable('locations')
            && Schema::hasColumn('locations', 'warehouse_id')
            && DB::table('locations')->whereNotNull('warehouse_id')->exists()) {
            throw new RuntimeException(
                'Location-to-warehouse links exist. Preserve them with a forward migration instead of rolling back.',
            );
        }

        if (! Schema::hasTable('transport_company_settings')) {
            Schema::create('transport_company_settings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('origin_company_id')
                    ->nullable()
                    ->constrained('companies')
                    ->restrictOnDelete();
                $table->timestamps();
            });
            DB::table('transport_company_settings')->insert([
                'origin_company_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('locations') && Schema::hasColumn('locations', 'warehouse_id')) {
            Schema::table('locations', function (Blueprint $table): void {
                $table->dropForeign(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }
    }
};
