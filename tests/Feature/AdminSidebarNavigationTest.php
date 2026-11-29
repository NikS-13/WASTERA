<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_sidebar_links_to_digital_education_management_with_page_tabs(): void
    {
        $this->assertSame('/admin', route('admin.login', [], false));
        $this->assertSame('/admin/dashboard', route('admin.dashboard', [], false));

        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($administrator, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kelola Halaman Publik')
            ->assertSee('href="'.route('admin.public-pages.index', 'home').'"', false)
            ->assertSee('Kelola Digitalisasi & Edukasi')
            ->assertSee('href="'.route('admin.public-content.index', ['type' => 'digitalization']).'"', false)
            ->assertSee('MASTER DATA')
            ->assertSee('MANAJEMEN PENGGUNA & HAK AKSES');
        $header = Str::between($response->getContent(), '<header class="internal-topbar">', '</header>');

        $sidebar = Str::before($response->getContent(), '</nav>');

        $this->assertStringNotContainsString('<summary class="internal-nav-section-toggle">', $sidebar);
        $this->assertStringNotContainsString(route('admin.public-content.index', ['type' => 'education']), $sidebar);
        $this->assertStringNotContainsString('href="'.route('admin.roles.index').'"', $sidebar);

        $this->assertStringNotContainsString('href="'.route('guest.digitalization').'"', $sidebar);
        $this->assertStringNotContainsString('href="'.route('guest.education').'"', $sidebar);
        $this->assertStringNotContainsString('Konten publik', $sidebar);
        $this->assertStringNotContainsString('ADMINISTRASI', $sidebar);
        $this->assertStringNotContainsString('Beranda publik', $header);
        $this->assertStringContainsString('Pengingat Invoice', $sidebar);
        $this->assertStringNotContainsString('data-open-internal-form', $sidebar);

        $managementPage = $this->get(route('admin.public-content.index', ['type' => 'digitalization']))
            ->assertOk()
            ->assertSee('<nav class="internal-page-tabs" aria-label="Pilih bagian Digitalisasi dan Edukasi">', false);
        $tabs = Str::between($managementPage->getContent(), '<nav class="internal-page-tabs"', '</nav>');

        foreach ([
            'Digitalisasi &amp; Edukasi',
            'Edukasi Limbah',
            'Klasifikasi',
            'Video Edukasi',
            'Panduan Pengelolaan',
            'Kamus Istilah',
            'Simulasi Tonase',
            'Kuis',
            'Regulasi',
        ] as $label) {
            $this->assertStringContainsString($label, $tabs);
        }

        foreach ([
            route('admin.public-content.index', ['type' => 'digitalization']),
            route('admin.public-content.index', ['type' => 'education']),
            route('admin.public-content.index', ['type' => 'classification']),
            route('admin.public-content.index', ['type' => 'video']),
            route('admin.public-content.index', ['type' => 'guide']),
            route('admin.public-content.index', ['type' => 'glossary']),
            route('admin.digital-education.simulator.edit'),
            route('admin.digital-education.quiz.index'),
            route('admin.public-content.index', ['type' => 'regulation']),
        ] as $adminRoute) {
            $this->assertStringContainsString('href="'.$adminRoute.'"', $tabs);
        }

    }

    public function test_administrator_sidebar_only_shows_modules_the_account_can_access(): void
    {
            $administrator = User::factory()->create([
                'role' => Role::Admin,
                'is_active' => true,
            ]);
            $permissionOverrides = AccessPermission::query()
                ->get()
                ->mapWithKeys(fn (AccessPermission $permission): array => [
                    $permission->getKey() => ['is_granted' => $permission->key === 'public-pages.manage'],
                ])
                ->all();

            $administrator->permissionOverrides()->sync($permissionOverrides);
            $administrator->clearPermissionCache();

            $response = $this->actingAs($administrator, 'admin')
                ->get(route('admin.public-pages.index', 'home'))
                ->assertOk()
                ->assertSee('Kelola Halaman Publik')
                ->assertSee('href="'.route('admin.public-pages.index', 'home').'"', false)
                ->assertDontSee('Kelola Digitalisasi')
                ->assertDontSee('MASTER DATA')
                ->assertDontSee('MANAJEMEN PENGGUNA &amp; HAK AKSES');

            $sidebar = Str::before($response->getContent(), '</nav>');
            $this->assertStringNotContainsString(route('admin.public-content.index', ['type' => 'digitalization']), $sidebar);
            $this->assertStringNotContainsString(route('admin.master-data.index', 'vendors'), $sidebar);
            $this->assertStringNotContainsString(route('admin.admins.index'), $sidebar);
    }
}
