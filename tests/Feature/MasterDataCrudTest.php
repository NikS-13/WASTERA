<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Services\TransportWorkflow;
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

    public function test_vendor_rates_accept_grouped_or_plain_integer_rupiah_and_display_without_decimal_zeros(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Tarif Bulat', 'is_active' => true]);
        $wasteType = WasteType::query()->create([
            'name' => 'Material Tarif Bulat',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $payload = [
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $wasteType->getKey(),
            'effective_from' => '2026-01-01',
        ];

        $this->postJson(route('admin.master-data.store', 'vendor-rates'), [
            ...$payload,
            'rate' => '150.000',
        ])->assertCreated();

        $rateId = (int) DB::table('vendor_rates')->value('id');
        $this->assertSame(150000.0, (float) DB::table('vendor_rates')->where('id', $rateId)->value('rate'));

        $this->get(route('admin.master-data.edit', ['vendor-rates', $rateId]))
            ->assertOk()
            ->assertSee('value="150.000"', false);

        $this->putJson(route('admin.master-data.update', ['vendor-rates', $rateId]), [
            ...$payload,
            'rate' => '150000',
        ])->assertOk();

        $this->assertSame(150000.0, (float) DB::table('vendor_rates')->where('id', $rateId)->value('rate'));
        $this->get(route('admin.master-data.index', 'vendor-rates'))
            ->assertOk()
            ->assertSee('Rp150.000');

        $this->postJson(route('admin.master-data.store', 'vendor-rates'), [
            ...$payload,
            'rate' => '-150000',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('rate');
        $this->postJson(route('admin.master-data.store', 'vendor-rates'), [
            ...$payload,
            'rate' => '150.00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('rate');
    }

    public function test_vendor_rate_periods_cannot_overlap_for_the_same_vendor_and_material(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Periode', 'is_active' => true]);
        $otherVendor = Vendor::query()->create(['name' => 'Vendor Periode Lain', 'is_active' => true]);
        $material = WasteType::query()->create([
            'name' => 'Material Periode',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $otherMaterial = WasteType::query()->create([
            'name' => 'Material Periode Lain',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $url = route('admin.master-data.store', 'vendor-rates');
        $base = [
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '150000',
        ];

        $this->postJson($url, [
            ...$base,
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-03-31',
        ])->assertCreated();

        $this->postJson($url, [
            ...$base,
            'effective_from' => '2026-03-31',
            'effective_to' => '2026-04-30',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.effective_from.0', 'Tarif untuk vendor dan material ini sudah tersedia pada periode tersebut.');

        $this->postJson($url, [
            ...$base,
            'effective_from' => '2026-04-01',
        ])->assertCreated();

        $this->postJson($url, [
            ...$base,
            'effective_from' => '2026-05-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('effective_from');

        $this->postJson($url, [
            ...$base,
            'vendor_id' => $otherVendor->getKey(),
            'effective_from' => '2026-02-01',
        ])->assertCreated();

        $this->postJson($url, [
            ...$base,
            'waste_type_id' => $otherMaterial->getKey(),
            'effective_from' => '2026-02-01',
        ])->assertCreated();

        DB::table('vendor_rates')->insert([
            'vendor_id' => $otherVendor->getKey(),
            'waste_type_id' => $otherMaterial->getKey(),
            'rate' => '125000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-01-31',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->postJson($url, [
            ...$base,
            'vendor_id' => $otherVendor->getKey(),
            'waste_type_id' => $otherMaterial->getKey(),
            'effective_from' => '2026-01-31',
        ])->assertCreated();
    }

    public function test_editing_vendor_rate_cannot_create_an_overlapping_period(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Edit Periode', 'is_active' => true]);
        $material = WasteType::query()->create([
            'name' => 'Material Edit Periode',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $firstRate = DB::table('vendor_rates')->insertGetId([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '100000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-01-31',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('vendor_rates')->insert([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '120000.00',
            'effective_from' => '2026-02-01',
            'effective_to' => '2026-03-31',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->putJson(route('admin.master-data.update', ['vendor-rates', $firstRate]), [
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '110000',
            'effective_from' => '2026-03-01',
            'effective_to' => '2026-04-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('effective_from');
    }

    public function test_inactive_vendor_rate_cannot_be_reactivated_over_an_active_period(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Aktifkan Tarif', 'is_active' => true]);
        $material = WasteType::query()->create([
            'name' => 'Material Aktifkan Tarif',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $inactiveRateId = DB::table('vendor_rates')->insertGetId([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '100000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-03-31',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('vendor_rates')->insert([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $material->getKey(),
            'rate' => '120000.00',
            'effective_from' => '2026-02-01',
            'effective_to' => '2026-04-30',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->patch(route('admin.master-data.status', ['vendor-rates', $inactiveRateId]))
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseHas('vendor_rates', [
            'id' => $inactiveRateId,
            'is_active' => false,
        ]);
    }

    public function test_vendor_rate_forms_only_offer_active_materials_and_preserve_inactive_history(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Material Aktif', 'is_active' => true]);
        $activeMaterial = WasteType::query()->create([
            'name' => 'Material Aktif',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $inactiveMaterial = WasteType::query()->create([
            'name' => 'Material Nonaktif Riwayat',
            'category' => 'Non-B3',
            'is_active' => false,
        ]);
        $rateId = DB::table('vendor_rates')->insertGetId([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $inactiveMaterial->getKey(),
            'rate' => '150000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('admin.master-data.create', 'vendor-rates'))
            ->assertOk()
            ->assertSee('Material Aktif')
            ->assertDontSee('Material Nonaktif Riwayat');

        $this->get(route('admin.master-data.edit', ['vendor-rates', $rateId]))
            ->assertOk()
            ->assertSee('Material Nonaktif Riwayat · Non-B3 · Nonaktif')
            ->assertSee('selected', false);

        $this->postJson(route('admin.master-data.store', 'vendor-rates'), [
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $inactiveMaterial->getKey(),
            'rate' => '175000',
            'effective_from' => '2027-01-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('waste_type_id');

        $this->putJson(route('admin.master-data.update', ['vendor-rates', $rateId]), [
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $inactiveMaterial->getKey(),
            'rate' => '150000',
            'effective_from' => '2026-01-01',
        ])->assertOk();

        $this->assertDatabaseHas('vendor_rates', [
            'id' => $rateId,
            'waste_type_id' => $inactiveMaterial->getKey(),
        ]);
        $this->assertDatabaseHas('waste_types', [
            'id' => $inactiveMaterial->getKey(),
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('waste_types', [
            'id' => $activeMaterial->getKey(),
            'is_active' => true,
        ]);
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

    public function test_location_form_includes_company_and_warehouse_options_and_validates_company_relationship(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $company = Company::query()->create(['name' => 'PT Lokasi Uji', 'is_active' => true]);
        $coordinates = ['latitude' => -6.2, 'longitude' => 107.1];
        $warehouse = Warehouse::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Gudang Lokasi Uji',
            'address' => 'Alamat Gudang Uji',
            'is_active' => true,
        ]);

        $createResponse = $this->get(route('admin.master-data.create', 'locations'))
            ->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('name="location_type"', false)
            ->assertSee('name="warehouse_id"', false)
            ->assertDontSee('name="name"', false)
            ->assertSee('data-location-warehouse-field', false)
            ->assertSee('PT Lokasi Uji')
            ->assertSee('Gudang Lokasi Uji');
        $this->assertLocationWarehouseFieldVisibility($createResponse->getContent(), true);

        $this->postJson(route('admin.master-data.store', 'locations'), [
            'company_id' => $company->getKey(),
            'location_type' => 'asal',
            'address' => 'Alamat WWT',
            'warehouse_id' => $warehouse->getKey(),
            ...$coordinates,
        ])->assertCreated();

        $location = Location::query()->where('company_id', $company->getKey())->sole();
        $this->assertSame('', $location->name);
        $this->assertSame($company->getKey(), $location->company_id);
        $this->assertSame($warehouse->getKey(), $location->warehouse_id);
        $this->assertSame('PT Lokasi Uji', $location->company->name);
        $location->update($coordinates);
        $this->assertLocationWarehouseFieldVisibility(
            $this->get(route('admin.master-data.edit', ['locations', $location->getKey()]))->getContent(),
            false,
        );

        $this->postJson(route('admin.master-data.store', 'locations'), [
            'company_id' => $company->getKey(),
            'location_type' => 'tujuan',
            'warehouse_id' => $warehouse->getKey(),
            'address' => 'Alamat Tujuan',
        ])->assertCreated();
        $this->assertDatabaseHas('locations', [
            'name' => '',
            'location_type' => 'tujuan',
            'warehouse_id' => null,
        ]);

        $this->postJson(route('admin.master-data.store', 'locations'), [
            'company_id' => $company->getKey(),
            'location_type' => 'tujuan',
            'address' => 'Alamat Tujuan',
            'warehouse_id' => null,
        ])->assertCreated();

        $this->postJson(route('admin.master-data.store', 'locations'), [
            'company_id' => $company->getKey(),
            'location_type' => 'asal',
            'address' => '',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.address.0', 'Alamat lengkap lokasi wajib diisi.');

        $this->putJson(route('admin.master-data.update', ['locations', $location->getKey()]), [
            'company_id' => $company->getKey(),
            'location_type' => 'tujuan',
            'address' => 'Alamat WWT Diperbarui',
        ])->assertOk();
        $this->assertDatabaseHas('locations', [
            'id' => $location->getKey(),
            'location_type' => 'tujuan',
            'address' => 'Alamat WWT Diperbarui',
            'warehouse_id' => null,
            ...$coordinates,
        ]);

        $destinationEditResponse = $this->get(route('admin.master-data.edit', ['locations', $location->getKey()]))
            ->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('value="'.$company->getKey().'"', false)
            ->assertSee('selected', false)
            ->assertDontSee('name="name"', false);
        $this->assertLocationWarehouseFieldVisibility($destinationEditResponse->getContent(), true);

        $legacyLocation = Location::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Nama lokasi historis',
            'location_type' => 'asal',
            'address' => 'Alamat historis',
            'is_active' => true,
        ]);
        $this->putJson(route('admin.master-data.update', ['locations', $legacyLocation->getKey()]), [
            'company_id' => $company->getKey(),
            'location_type' => 'asal',
            'address' => 'Alamat historis diperbarui',
        ])->assertOk();
        $this->assertSame('Nama lokasi historis', $legacyLocation->fresh()->name);
        $this->get(route('admin.master-data.index', 'locations'))
            ->assertOk()
            ->assertDontSee('Nama lokasi')
            ->assertDontSee('Nama lokasi historis');
    }

    public function test_warehouse_create_refreshes_list_and_names_are_unique_per_company(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $firstCompany = Company::query()->create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
        $secondCompany = Company::query()->create(['name' => 'Perusahaan Penerima', 'is_active' => true]);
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

        $this->get(route('admin.master-data.create', 'warehouses'))
            ->assertOk()
            ->assertSee('PT Indah Kiat Karawang')
            ->assertSee('Perusahaan Penerima');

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
        $company = Company::query()->create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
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
        $company = Company::query()->create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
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

    public function test_driver_crud_creates_once_validates_updates_and_deletes_by_driver_id(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Sopir CRUD', 'is_active' => true]);
        $storeUrl = route('admin.master-data.store', 'drivers');

        $this->postJson($storeUrl, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vendor_id', 'name', 'phone']);

        $this->postJson($storeUrl, [
            'vendor_id' => $vendor->getKey(),
            'name' => 'Sopir CRUD Uji',
            'phone' => '08123456789',
        ])->assertCreated()
            ->assertJsonPath('message', 'Sopir berhasil ditambahkan.');

        $driver = Driver::query()->sole();
        $this->assertDatabaseCount('drivers', 1);
        $indexResponse = $this->get(route('admin.master-data.index', 'drivers'))->assertOk();
        $this->assertSame(1, substr_count($indexResponse->getContent(), 'Sopir CRUD Uji'));

        $updateUrl = route('admin.master-data.update', ['drivers', $driver->getKey()]);
        $this->putJson($updateUrl, [
            'vendor_id' => $vendor->getKey(),
            'name' => 'Sopir CRUD Diperbarui',
            'phone' => '08987654321',
        ])->assertOk()
            ->assertJsonPath('message', 'Sopir berhasil diperbarui.');

        $this->assertDatabaseHas('drivers', [
            'id' => $driver->getKey(),
            'name' => 'Sopir CRUD Diperbarui',
            'phone' => '08987654321',
        ]);

        $destroyUrl = route('admin.master-data.destroy', ['drivers', $driver->getKey()]);
        $this->delete($destroyUrl)
            ->assertRedirect(route('admin.master-data.index', 'drivers'));
        $this->assertDatabaseMissing('drivers', ['id' => $driver->getKey()]);
        $this->delete($destroyUrl)->assertNotFound();
    }

    public function test_driver_used_by_a_transaction_cannot_be_deleted(): void
    {
        $administrator = $this->administrator();
        $this->actingAs($administrator, 'admin');
        $vendor = Vendor::query()->create(['name' => 'Vendor Sopir Terpakai', 'is_active' => true]);
        $driver = Driver::query()->create([
            'vendor_id' => $vendor->getKey(),
            'name' => 'Sopir Transaksi',
            'phone' => '08123456789',
            'is_active' => true,
        ]);
        $vehicle = Vehicle::query()->create([
            'vendor_id' => $vendor->getKey(),
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'B 1234 XYZ',
            'is_active' => true,
        ]);
        $wasteType = WasteType::query()->create([
            'name' => 'Material Sopir',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $originCompany = Company::query()->create(['name' => 'PT Asal Sopir', 'is_active' => true]);
        $destinationCompany = Company::query()->create(['name' => 'PT Tujuan Sopir', 'is_active' => true]);
        $origin = Location::query()->create([
            'company_id' => $originCompany->getKey(),
            'name' => 'Lokasi Asal Sopir',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::query()->create([
            'company_id' => $destinationCompany->getKey(),
            'name' => 'Lokasi Tujuan Sopir',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $transaction = app(TransportWorkflow::class)->createTransaction([
            'scheduled_at' => now()->addHour(),
            'iml_number' => '55000102',
            'vendor_id' => $vendor->getKey(),
            'vehicle_id' => $vehicle->getKey(),
            'driver_id' => $driver->getKey(),
            'waste_type_id' => $wasteType->getKey(),
            'origin_location_id' => $origin->getKey(),
            'destination_location_id' => $destination->getKey(),
            'document_tonnage' => '900.000',
            'notes' => null,
        ], $administrator);

        $this->assertInstanceOf(TransportTransaction::class, $transaction);
        $this->delete(route('admin.master-data.destroy', ['drivers', $driver->getKey()]))
            ->assertSessionHasErrors('master_data');
        $this->assertDatabaseHas('drivers', ['id' => $driver->getKey()]);
        $this->assertDatabaseHas('transport_transactions', [
            'id' => $transaction->getKey(),
            'driver_id' => $driver->getKey(),
        ]);
    }

    public function test_all_admin_master_data_resources_support_list_update_and_delete(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $tables = [
            'companies' => 'companies',
            'vendors' => 'vendors',
            'waste-types' => 'waste_types',
            'vehicles' => 'vehicles',
            'drivers' => 'drivers',
            'locations' => 'locations',
            'warehouses' => 'warehouses',
            'vendor-rates' => 'vendor_rates',
        ];
        $create = function (string $resource, array $data) use ($tables): int {
            $this->postJson(route('admin.master-data.store', $resource), $data)->assertCreated();

            return (int) DB::table($tables[$resource])->orderByDesc('id')->value('id');
        };

        $companyId = $create('companies', ['name' => 'PT CRUD Sebelum']);
        $warehouseCompanyId = $create('companies', ['name' => 'PT Pindo Deli']);
        $vendorId = $create('vendors', ['name' => 'Vendor CRUD Sebelum']);
        $wasteTypeId = $create('waste-types', [
            'name' => 'Material CRUD Sebelum',
            'category' => 'B3',
        ]);
        $vehicleId = $create('vehicles', [
            'vendor_id' => $vendorId,
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'B 1234 CRUD',
        ]);
        $driverId = $create('drivers', [
            'vendor_id' => $vendorId,
            'name' => 'Sopir CRUD Sebelum',
            'phone' => '08123456789',
        ]);
        $locationId = $create('locations', [
            'company_id' => $companyId,
            'name' => 'Lokasi CRUD Sebelum',
            'location_type' => 'asal',
            'address' => 'Alamat Lokasi CRUD',
        ]);
        $warehouseId = $create('warehouses', [
            'company_id' => $warehouseCompanyId,
            'name' => 'Gudang CRUD Sebelum',
            'address' => 'Alamat Gudang CRUD',
        ]);
        $vendorRateId = $create('vendor-rates', [
            'vendor_id' => $vendorId,
            'waste_type_id' => $wasteTypeId,
            'rate' => '10000',
            'effective_from' => '2026-01-01',
        ]);

        $updates = [
            'companies' => [$companyId, ['name' => 'PT CRUD Sesudah'], 'PT CRUD Sesudah'],
            'vendors' => [$vendorId, ['name' => 'Vendor CRUD Sesudah'], 'Vendor CRUD Sesudah'],
            'waste-types' => [$wasteTypeId, ['name' => 'Material CRUD Sesudah', 'category' => 'B3'], 'Material CRUD Sesudah'],
            'vehicles' => [$vehicleId, [
                'vendor_id' => $vendorId,
                'vehicle_type' => 'Wing Box',
                'plate_number' => 'B 5678 CRUD',
            ], 'B 5678 CRUD'],
            'drivers' => [$driverId, [
                'vendor_id' => $vendorId,
                'name' => 'Sopir CRUD Sesudah',
                'phone' => '08987654321',
            ], 'Sopir CRUD Sesudah'],
            'locations' => [$locationId, [
                'company_id' => $companyId,
                'location_type' => 'asal',
                'address' => 'Alamat Lokasi CRUD Diperbarui',
                'warehouse_id' => null,
            ], 'PT CRUD Sesudah'],
            'warehouses' => [$warehouseId, [
                'company_id' => $warehouseCompanyId,
                'name' => 'Gudang CRUD Sesudah',
                'address' => 'Alamat Gudang CRUD Diperbarui',
            ], 'Gudang CRUD Sesudah'],
            'vendor-rates' => [$vendorRateId, [
                'vendor_id' => $vendorId,
                'waste_type_id' => $wasteTypeId,
                'rate' => '12000',
                'effective_from' => '2026-01-01',
            ], 'Rp12.000'],
        ];

        foreach ($updates as $resource => [$recordId, $data, $expectedListValue]) {
            $this->putJson(route('admin.master-data.update', [$resource, $recordId]), $data)->assertOk();
            $this->get(route('admin.master-data.index', $resource))
                ->assertOk()
                ->assertSee($expectedListValue);
        }

        foreach ([
            'vendor-rates' => $vendorRateId,
            'drivers' => $driverId,
            'vehicles' => $vehicleId,
            'locations' => $locationId,
            'warehouses' => $warehouseId,
            'waste-types' => $wasteTypeId,
            'companies' => $companyId,
            'vendors' => $vendorId,
        ] as $resource => $recordId) {
            $this->delete(route('admin.master-data.destroy', [$resource, $recordId]))
                ->assertRedirect(route('admin.master-data.index', $resource));
            $this->assertDatabaseMissing($tables[$resource], ['id' => $recordId]);
        }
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

    private function assertLocationWarehouseFieldVisibility(string $html, bool $hidden): void
    {
        $matched = preg_match(
            '/<div class="internal-field"\s+data-location-warehouse-field(?<hidden>\s+hidden)?\s*>/s',
            $html,
            $matches,
        );

        $this->assertSame(1, $matched);
        $this->assertSame($hidden, isset($matches['hidden']) && trim($matches['hidden']) !== '');
    }
}
