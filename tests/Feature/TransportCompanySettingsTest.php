<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Location;
use App\Models\TransportCompanySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportCompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_configures_origin_company_by_database_record_id(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $unrelatedCompany = Company::query()->create([
            'name' => 'PT Perusahaan Lain',
            'is_active' => true,
        ]);
        $originCompany = Company::query()->create([
            'name' => 'PT Indah Kiat Karawang',
            'is_active' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.transport-company-settings.edit'))
            ->assertOk()
            ->assertSee('PT Indah Kiat Karawang')
            ->assertSee('name="origin_company_id"', false);

        $this->put(route('admin.transport-company-settings.update'), [
            'origin_company_id' => $originCompany->id,
        ])->assertRedirect(route('admin.transport-company-settings.edit'))
            ->assertSessionHas('status');

        $this->assertSame(
            $originCompany->id,
            (int) TransportCompanySetting::query()->firstOrFail()->origin_company_id,
        );
        $this->assertNotSame(
            $unrelatedCompany->id,
            (int) TransportCompanySetting::query()->firstOrFail()->origin_company_id,
        );

        $originCompany->update(['is_active' => false]);
        $this->put(route('admin.transport-company-settings.update'), [
            'origin_company_id' => $originCompany->id,
        ])->assertSessionHasErrors('origin_company_id');
        $this->assertSame(
            $originCompany->id,
            (int) TransportCompanySetting::query()->firstOrFail()->origin_company_id,
        );
    }

    public function test_unconfigured_origin_displays_clear_message_and_provides_no_origin_locations(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create([
            'name' => 'PT Indah Kiat Karawang',
            'is_active' => true,
        ]);
        $receiver = Company::query()->create([
            'name' => 'PT Penerima',
            'is_active' => true,
        ]);
        Location::query()->create([
            'company_id' => $company->id,
            'name' => 'WWT',
            'location_type' => 'asal',
            'address' => 'Alamat WWT',
            'is_active' => true,
        ]);
        $destination = Location::query()->create([
            'company_id' => $receiver->id,
            'name' => 'Pabrik Penerima',
            'location_type' => 'tujuan',
            'address' => 'Alamat Penerima',
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('Perusahaan asal utama belum dikonfigurasi atau tidak aktif.');

        $token = $operator->createToken('unconfigured company options')->plainTextToken;
        $this->withToken($token)
            ->getJson(route('api.v1.transactions.options'))
            ->assertOk()
            ->assertJsonPath('data.origin_company', null)
            ->assertJsonPath('data.configuration_message', 'Perusahaan asal utama belum dikonfigurasi atau tidak aktif. Hubungi administrator.')
            ->assertJsonPath('data.origin_locations', []);

        $this->withToken($token)
            ->postJson(route('api.v1.transactions.store'), [
                'origin_location_id' => Location::query()->where('company_id', $company->id)->value('id'),
                'destination_location_id' => $destination->id,
                'destination_company_id' => $receiver->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('origin_location_id');
    }

    public function test_location_options_follow_configured_origin_selected_receiver_and_location_type(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $originCompany = Company::query()->create([
            'name' => 'PT Indah Kiat Karawang',
            'is_active' => true,
        ]);
        $receiver = Company::query()->create([
            'name' => 'PT Penerima Terpilih',
            'is_active' => true,
        ]);
        $otherReceiver = Company::query()->create([
            'name' => 'PT Penerima Lain',
            'is_active' => true,
        ]);
        $inactiveReceiver = Company::query()->create([
            'name' => 'PT Penerima Tidak Aktif',
            'is_active' => false,
        ]);
        TransportCompanySetting::query()->firstOrFail()->update([
            'origin_company_id' => $originCompany->id,
        ]);

        $origin = Location::query()->create([
            'company_id' => $originCompany->id,
            'name' => 'WWT',
            'location_type' => 'asal',
            'address' => 'Alamat WWT',
            'is_active' => true,
        ]);
        $bothOrigin = Location::query()->create([
            'company_id' => $originCompany->id,
            'name' => 'Power Plant',
            'location_type' => 'keduanya',
            'address' => 'Alamat Power Plant',
            'is_active' => true,
        ]);
        $wrongOriginType = Location::query()->create([
            'company_id' => $originCompany->id,
            'name' => 'Tujuan di Perusahaan Asal',
            'location_type' => 'tujuan',
            'address' => 'Alamat Tidak Sesuai',
            'is_active' => true,
        ]);
        $wrongOriginOwner = Location::query()->create([
            'company_id' => $otherReceiver->id,
            'name' => 'Asal di Perusahaan Tujuan',
            'location_type' => 'asal',
            'address' => 'Alamat Tidak Sesuai',
            'is_active' => true,
        ]);
        $destination = Location::query()->create([
            'company_id' => $receiver->id,
            'name' => 'Pabrik Penerima',
            'location_type' => 'tujuan',
            'address' => 'Alamat Penerima',
            'is_active' => true,
        ]);
        $bothDestination = Location::query()->create([
            'company_id' => $receiver->id,
            'name' => 'Lokasi Penerima Kedua',
            'location_type' => 'keduanya',
            'address' => 'Alamat Kedua',
            'is_active' => true,
        ]);
        $otherCompanyDestination = Location::query()->create([
            'company_id' => $otherReceiver->id,
            'name' => 'Lokasi Tujuan Lain',
            'location_type' => 'tujuan',
            'address' => 'Alamat Lain',
            'is_active' => true,
        ]);
        Location::query()->create([
            'company_id' => $inactiveReceiver->id,
            'name' => 'Lokasi Perusahaan Nonaktif',
            'location_type' => 'tujuan',
            'address' => 'Alamat Nonaktif',
            'is_active' => true,
        ]);

        $token = $operator->createToken('filtered company options')->plainTextToken;
        $options = $this->withToken($token)
            ->getJson(route('api.v1.transactions.options', [
                'destination_company_id' => $receiver->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.origin_company.id', $originCompany->id)
            ->assertJsonPath('data.destination_companies.0.id', $otherReceiver->id);

        $this->assertEqualsCanonicalizing(
            [$origin->id, $bothOrigin->id],
            array_column($options->json('data.origin_locations'), 'id'),
        );
        $this->assertEqualsCanonicalizing(
            [$destination->id, $bothDestination->id],
            array_column($options->json('data.destination_locations'), 'id'),
        );
        $this->assertNotContains($wrongOriginType->id, array_column($options->json('data.origin_locations'), 'id'));
        $this->assertNotContains($wrongOriginOwner->id, array_column($options->json('data.origin_locations'), 'id'));
        $this->assertNotContains($otherCompanyDestination->id, array_column($options->json('data.destination_locations'), 'id'));
        $this->assertNotContains(
            $inactiveReceiver->id,
            array_column($options->json('data.destination_companies'), 'id'),
        );
    }
}
