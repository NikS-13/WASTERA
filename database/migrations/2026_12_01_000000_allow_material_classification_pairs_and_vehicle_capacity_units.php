<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waste_types', function (Blueprint $table): void {
            $table->dropUnique('waste_types_name_unique');
            $table->unique(['name', 'category'], 'waste_types_name_category_unique');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->string('capacity_unit', 8)->nullable()->after('capacity');
        });
    }

    public function down(): void
    {
        $hasDuplicateNames = DB::table('waste_types')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateNames) {
            throw new RuntimeException('Cannot restore globally unique material names while cross-classification duplicates exist.');
        }

        Schema::table('waste_types', function (Blueprint $table): void {
            $table->dropUnique('waste_types_name_category_unique');
            $table->unique('name', 'waste_types_name_unique');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropColumn('capacity_unit');
        });
    }
};
