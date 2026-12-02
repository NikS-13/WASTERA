<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WasteType;
use Illuminate\Database\Events\QueryExecuted;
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

    public function test_vehicle_can_be_created_and_edited_with_only_required_master_data_fields(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Kendaraan', 'is_active' => true]);
        $url = route('admin.master-data.store', 'vehicles');

        $this->postJson($url, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vendor_id', 'vehicle_type', 'plate_number']);

        $this->postJson($url, [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'T 1234 ABC',
        ])->assertCreated();

        $this->postJson($url, [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'T 1234 ABC',
        ])->assertUnprocessable()->assertJsonValidationErrors('plate_number');

        $vehicle = Vehicle::query()->sole();
        DB::table('vehicles')->where('id', $vehicle->getKey())->update([
            'capacity' => '10.000',
            'capacity_unit' => 'ton',
        ]);

        $this->putJson(route('admin.master-data.update', ['vehicles', $vehicle->getKey()]), [
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Wing Box',
            'plate_number' => 'T 1234 ABC',
        ])->assertOk();

        $this->assertDatabaseHas('vehicles', [
            'id' => $vehicle->getKey(),
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Wing Box',
            'plate_number' => 'T 1234 ABC',
            'capacity' => '10.000',
            'capacity_unit' => 'ton',
        ]);

        $this->get(route('admin.master-data.create', 'vehicles'))
            ->assertOk()
            ->assertDontSee('name="capacity"', false)
            ->assertDontSee('name="capacity_unit"', false);
        $this->get(route('admin.master-data.edit', ['vehicles', $vehicle->getKey()]))
            ->assertOk()
            ->assertDontSee('name="capacity"', false)
            ->assertDontSee('name="capacity_unit"', false);
    }

    public function test_location_form_loads_only_company_options_and_crud_preserves_company_relation(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $company = Company::query()->create(['name' => 'PT Lokasi Uji', 'is_active' => true]);
        $companyOptionQueries = [];
        $unrelatedMasterQueries = [];

        DB::listen(static function (QueryExecuted $query) use (&$companyOptionQueries, &$unrelatedMasterQueries): void {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'from "companies"')) {
                $companyOptionQueries[] = $sql;
            }

            foreach (['vendors', 'vehicles', 'drivers', 'waste_types', 'vendor_rates', 'warehouses'] as $table) {
                if (str_contains($sql, 'from "'.$table.'"')) {
                    $unrelatedMasterQueries[] = $sql;
                }
            }
        });

        $this->get(route('admin.master-data.create', 'locations'))
            ->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('PT Lokasi Uji');

        $this->assertCount(1, $companyOptionQueries);
        $this->assertStringContainsString('select "name", "id" from "companies"', $companyOptionQueries[0]);
        $this->assertSame([], $unrelatedMasterQueries);

        $this->postJson(route('admin.master-data.store', 'locations'), [
            'company_id' => $company->getKey(),
            'name' => 'WWT',
            'location_type' => 'keduanya',
            'address' => 'Alamat WWT',
        ])->assertCreated();

        $location = Location::query()->where('name', 'WWT')->sole();
        $this->assertSame($company->getKey(), $location->company_id);
        $this->assertSame('PT Lokasi Uji', $location->company->name);

        $this->get(route('admin.master-data.edit', ['locations', $location->getKey()]))
            ->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('value="'.$company->getKey().'" selected', false)
            ->assertSee('value="WWT"', false);
    }

    public function test_warehouse_create_refreshes_list_and_names_are_unique_per_company(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $firstCompany = Company::query()->create(['name' => 'PT Gudang Pertama', 'is_active' => true]);
        $secondCompany = Company::query()->create(['name' => 'PT Gudang Kedua', 'is_active' => true]);
        $url = route('admin.master-data.store', 'warehouses');
        $warehouseData = [
            'company_id' => $firstCompany->getKey(),
            'name' => 'Gudang Sentral',
            'address' => 'Alamat Gudang Sentral',
        ];

        $this->postJson($url, $warehouseData)
            ->assertCreated()
            ->assertJsonPath('message', 'Gudang berhasil ditambahkan.');
        $this->assertDatabaseHas('warehouses', $warehouseData);

        $this->get(route('admin.master-data.index', 'warehouses'))
            ->assertOk()
            ->assertSee('Gudang Sentral')
            ->assertSee('Alamat Gudang Sentral');

        $this->postJson($url, $warehouseData)
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama gudang sudah terdaftar pada perusahaan ini.');

        $this->postJson($url, [
            ...$warehouseData,
            'company_id' => $secondCompany->getKey(),
        ])->assertCreated();

        $this->assertSame(2, Warehouse::query()->where('name', 'Gudang Sentral')->count());
    }

    public function test_warehouse_edit_ignores_its_own_name_and_address_is_required(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $company = Company::query()->create(['name' => 'PT Gudang Edit', 'is_active' => true]);
        $warehouse = Warehouse::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Gudang Lama',
            'address' => 'Alamat Lama',
            'is_active' => true,
        ]);
        $updateUrl = route('admin.master-data.update', ['warehouses', $warehouse->getKey()]);

        $this->putJson($updateUrl, [
            'company_id' => $company->getKey(),
            'name' => 'Gudang Lama',
            'address' => 'Alamat Diperbarui',
        ])->assertOk();

        $this->assertDatabaseHas('warehouses', [
            'id' => $warehouse->getKey(),
            'address' => 'Alamat Diperbarui',
        ]);

        $this->putJson($updateUrl, [
            'company_id' => $company->getKey(),
            'name' => 'Gudang Lama',
            'address' => '',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.address.0', 'Alamat lengkap gudang wajib diisi.');

        $formResponse = $this->get(route('admin.master-data.create', 'warehouses'))->assertOk();
        $this->assertMatchesRegularExpression(
            '/<textarea[^>]*name="address"[^>]*required/s',
            $formResponse->getContent(),
        );
    }

    public function test_concurrent_warehouse_duplicate_is_returned_as_a_validation_error(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $company = Company::query()->create(['name' => 'PT Gudang Race', 'is_active' => true]);
        $injectedDuplicate = false;

        DB::listen(static function (QueryExecuted $query) use (&$injectedDuplicate, $company): void {
            $sql = strtolower(ltrim($query->sql));
            if ($injectedDuplicate || ! str_starts_with($sql, 'select count(') || ! str_contains($sql, 'from "warehouses"')) {
                return;
            }

            $injectedDuplicate = true;
            DB::table('warehouses')->insert([
                'company_id' => $company->getKey(),
                'name' => 'Gudang Serentak',
                'address' => 'Alamat Gudang Serentak',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->postJson(route('admin.master-data.store', 'warehouses'), [
            'company_id' => $company->getKey(),
            'name' => 'Gudang Serentak',
            'address' => 'Alamat Gudang Serentak',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama gudang sudah terdaftar pada perusahaan ini.');

        $this->assertTrue($injectedDuplicate);
        $this->assertSame(1, Warehouse::query()->where('name', 'Gudang Serentak')->count());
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
