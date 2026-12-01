<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('name')->index();
            $table->string('phone', 40);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index(['vendor_id', 'is_active']);
        });

        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name')->index();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->foreignId('driver_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('document_snapshot')->nullable();
        });

        $transactions = DB::table('transport_transactions as transactions')
            ->leftJoin('vendors', 'vendors.id', '=', 'transactions.vendor_id')
            ->leftJoin('vehicles', 'vehicles.id', '=', 'transactions.vehicle_id')
            ->leftJoin('waste_types', 'waste_types.id', '=', 'transactions.waste_type_id')
            ->leftJoin('locations as origins', 'origins.id', '=', 'transactions.origin_location_id')
            ->leftJoin('locations as destinations', 'destinations.id', '=', 'transactions.destination_location_id')
            ->select([
                'transactions.id as transaction_id',
                'vendors.name as vendor_name',
                'vehicles.plate_number as vehicle_plate_number',
                'vehicles.vehicle_type as vehicle_type',
                'waste_types.name as waste_type_name',
                'waste_types.category as waste_type_category',
                'origins.name as origin_name',
                'origins.address as origin_address',
                'destinations.name as destination_name',
                'destinations.address as destination_address',
            ]);

        $transactions->chunkById(500, function ($records): void {
            foreach ($records as $record) {
                $snapshot = [
                    'vendor' => ['name' => $record->vendor_name],
                    'vehicle' => [
                        'plate_number' => $record->vehicle_plate_number,
                        'vehicle_type' => $record->vehicle_type,
                    ],
                    'driver' => null,
                    'waste_type' => [
                        'name' => $record->waste_type_name,
                        'category' => $record->waste_type_category,
                    ],
                    'origin' => [
                        'company_name' => null,
                        'name' => $record->origin_name,
                        'address' => $record->origin_address,
                    ],
                    'destination' => [
                        'company_name' => null,
                        'name' => $record->destination_name,
                        'address' => $record->destination_address,
                    ],
                    'warehouse' => null,
                ];

                DB::table('transport_transactions')
                    ->where('id', $record->transaction_id)
                    ->update(['document_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
            }
        }, 'transactions.id', 'transaction_id');
    }

    public function down(): void
    {
        $hasNewData = DB::table('companies')->exists()
            || DB::table('drivers')->exists()
            || DB::table('warehouses')->exists()
            || DB::table('locations')->whereNotNull('company_id')->exists()
            || DB::table('transport_transactions')
                ->whereNotNull('driver_id')
                ->orWhereNotNull('warehouse_id')
                ->orWhereNotNull('document_snapshot')
                ->exists();

        if ($hasNewData) {
            throw new RuntimeException('Company, driver, warehouse, or transport snapshot data exists. Preserve it with a forward migration instead of rolling back.');
        }

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->dropForeign(['driver_id']);
            $table->dropForeign(['warehouse_id']);
            $table->dropColumn(['driver_id', 'warehouse_id', 'document_snapshot']);
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('companies');
    }
};
