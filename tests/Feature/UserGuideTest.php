<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_guide_is_public_and_contains_only_general_information(): void
    {
        $this->get(route('guest.help.center'))
            ->assertOk()
            ->assertSee('Panduan Penggunaan WASTERA')
            ->assertSee('Kamus Istilah WASTERA')
            ->assertSee('Tara')
            ->assertSee('Informasi publik')
            ->assertDontSee('TRX-');
    }

    public function test_operational_guide_uses_the_authenticated_role_and_has_a_contextual_panel(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('help.center'))
            ->assertOk()
            ->assertSee('Panduan Penggunaan WASTERA')
            ->assertSee('Petugas Operasional')
            ->assertSee('Jadwal Pengangkutan')
            ->assertSee('data-open-user-guide', false)
            ->assertSee('data-user-guide-dialog', false)
            ->assertSee('sesuai permission akun');
    }

    public function test_administrator_guide_lists_available_settings_and_uses_page_context(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.help.center'))
            ->assertOk()
            ->assertSee('Kelola Pengguna')
            ->assertSee('Pengingat Invoice')
            ->assertSee('Hak Akses Role')
            ->assertSee('Admin utama');

        $this->get(route('admin.vendor-invoice-reminders.edit'))
            ->assertOk()
            ->assertSee('Pengingat Invoice')
            ->assertSee('Hari sebelum jatuh tempo')
            ->assertSee('Pengulangan keterlambatan');
    }

    public function test_location_guide_describes_company_ownership_and_optional_origin_warehouse(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.master-data.create', 'locations'))
            ->assertOk()
            ->assertSee('Perusahaan asal dan tujuan ditentukan dari pemilik lokasi yang dipilih pada jadwal.')
            ->assertSee('Gudang hanya tersedia untuk lokasi Asal')
            ->assertDontSee('perusahaan asal utama yang dipilih administrator');
    }
}
