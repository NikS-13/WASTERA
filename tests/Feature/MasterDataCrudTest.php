<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WasteType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MasterDataCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_names_are_unique_within_classification_and_modal_requests_return_json(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $url = route('admin.master-data.store', 'waste-types');

        $this->postJson($url, ['name' => 'Bottom Fly Ash', 'category' => 'B3'])
            ->assertCreated()
            ->assertJsonPath('message', 'Barang/Material berhasil ditambahkan.');
        $this->postJson($url, ['name' => 'Bottom Fly Ash', 'category' => 'Non-B3'])
            ->assertCreated();
        $this->postJson($url, ['name' => 'Bottom Fly Ash', 'category' => 'B3'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $nonB3Material = WasteType::query()->where('category', 'Non-B3')->firstOrFail();
        $updateUrl = route('admin.master-data.update', ['waste-types', $nonB3Material->getKey()]);
        $this->putJson($updateUrl, ['name' => 'Bottom Fly Ash', 'category' => 'B3'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
        $this->putJson($updateUrl, ['name' => 'Bottom Fly Ash Alternate', 'category' => 'Non-B3'])
            ->assertOk()
            ->assertJsonPath('message', 'Barang/Material berhasil diperbarui.');

        $this->assertDatabaseCount('waste_types', 2);
    }

    public function test_vehicle_requires_vendor_type_plate_and_capacity_unit_without_unit_conversion(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Kendaraan', 'is_active' => true]);
        $url = route('admin.master-data.store', 'vehicles');

        $this->postJson($url, [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'T 1234 ABC',
            'capacity' => '10',
        ])->assertUnprocessable()->assertJsonValidationErrors('capacity_unit');

        $this->postJson($url, [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'T 1234 ABC',
            'capacity' => '10',
            'capacity_unit' => 'ton',
        ])->assertCreated();

        $this->postJson($url, [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'T 1234 ABC',
            'capacity' => '10',
            'capacity_unit' => 'm3',
        ])->assertUnprocessable()->assertJsonValidationErrors('plate_number');

        $vehicle = Vehicle::query()->sole();
        $this->assertSame('10.000', $vehicle->getAttribute('capacity'));
        $this->assertSame('ton', $vehicle->getAttribute('capacity_unit'));
    }

    public function test_database_enforces_material_name_and_classification_uniqueness(): void
    {
        WasteType::query()->create([
            'name' => 'Bottom Fly Ash',
            'category' => 'B3',
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);
        DB::table('waste_types')->insert([
            'name' => 'Bottom Fly Ash',
            'category' => 'B3',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_creating_a_company_does_not_create_a_physical_location(): void
    {
        $this->actingAs($this->administrator(), 'admin')
            ->postJson(route('admin.master-data.store', 'companies'), ['name' => 'PT Indah Kiat Karawang'])
            ->assertCreated();

        $this->assertDatabaseHas('companies', ['name' => 'PT Indah Kiat Karawang']);
        $this->assertDatabaseCount('locations', 0);
    }

    public function test_vendor_legacy_account_is_not_shown_and_material_classification_is_visible_in_tariff_options(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create([
            'name' => 'Vendor Tarif',
            'is_active' => true,
            'xendit_account_number' => '001234567890',
        ]);
        WasteType::query()->create(['name' => 'Bottom Fly Ash', 'category' => 'B3', 'is_active' => true]);
        WasteType::query()->create(['name' => 'Bottom Fly Ash', 'category' => 'Non-B3', 'is_active' => true]);

        $this->get(route('admin.master-data.index', 'vendors'))
            ->assertOk()
            ->assertDontSee('Rekening Xendit legacy');
        $this->get(route('admin.master-data.edit', ['vendors', $vendor->getKey()]))
            ->assertOk()
            ->assertDontSee('name="xendit_account_number"', false);
        $this->get(route('admin.master-data.index', 'vendor-rates'))
            ->assertOk()
            ->assertSee('Tarif jasa per ton (Rp)');
        $this->get(route('admin.master-data.create', 'vendor-rates'))
            ->assertOk()
            ->assertSee('Tarif jasa pengangkutan per ton (Rp)')
            ->assertSee('Bottom Fly Ash · B3')
            ->assertSee('Bottom Fly Ash · Non-B3');
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
    }
}
