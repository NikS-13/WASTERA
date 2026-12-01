<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\AdminAccessChangeRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Location;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WasteType;
use App\Services\TransportWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PermissionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_uses_the_dedicated_admin_login(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
            'password' => Hash::make('Admin-password-123'),
        ]);

        $this->get('/admin')->assertOk();
        $this->post(route('login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('admin.login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($administrator, 'admin');
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('PANEL ADMINISTRATOR')
            ->assertDontSee('Lihat website publik')
            ->assertDontSee('href="'.route('guest.home').'"', false)
            ->assertDontSee('href="'.route('transactions.index').'"', false);
        $this->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Ruang kerja');
        $this->get(route('guest.login'))->assertOk()->assertSee('Login ke sistem');
    }

    public function test_admin_tab_context_is_preserved_in_vendor_modal_requests_and_redirects(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
            'password' => Hash::make('Admin-password-123'),
        ]);
        $context = 'a00000000-0000-4000-8000-000000000001';

        $this->post(route('admin.login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
            'context' => $context,
        ])->assertRedirect(route('admin.dashboard', ['context' => $context]));

        $this->get(route('admin.master-data.index', ['resource' => 'vendors', 'context' => $context]))
            ->assertOk()
            ->assertSee('<meta name="tab-auth-context" content="'.$context.'">', false);

        $this->get(route('admin.master-data.create', [
            'resource' => 'vendors',
            'context' => $context,
            'modal_frame' => '1',
        ]))
            ->assertOk()
            ->assertSee('data-internal-modal-frame', false)
            ->assertSee('Tambah Vendor')
            ->assertDontSee('Login Administrator');

        $this->post(route('admin.master-data.store', ['resource' => 'vendors', 'context' => $context]), [
            'context' => $context,
            'name' => 'Vendor Modal Konteks',
        ])->assertRedirect(route('admin.master-data.index', ['resource' => 'vendors', 'context' => $context]));

        $vendor = Vendor::query()->where('name', 'Vendor Modal Konteks')->firstOrFail();
        $this->get(route('admin.master-data.edit', [
            'resource' => 'vendors',
            'record' => $vendor->id,
            'context' => $context,
        ]))
            ->assertOk()
            ->assertSee('Kota/kabupaten/desa penerima')
            ->assertSee('name="street_line_1"', false)
            ->assertSee('Jangan ulangi kota/kabupaten di field ini.');

        $this->put(route('admin.master-data.update', [
            'resource' => 'vendors',
            'record' => $vendor->id,
            'context' => $context,
        ]), [
            'context' => $context,
            'name' => 'Vendor Modal Konteks',
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor terverifikasi',
        ])->assertRedirect(route('admin.master-data.index', ['resource' => 'vendors', 'context' => $context]));

        $vendor->refresh();
        $this->assertSame('Karawang Barat', $vendor->address);
        $this->assertSame('Jalan vendor terverifikasi', $vendor->street_line_1);
    }

    public function test_admin_can_replace_an_unreadable_legacy_vendor_account_without_reading_or_auditing_it(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $vendor = Vendor::create([
            'name' => 'Vendor Rekening Legacy Rusak',
            'is_active' => true,
        ]);
        DB::table('vendors')
            ->where('id', $vendor->id)
            ->update(['xendit_account_number' => 'invalid-vendor-account-ciphertext']);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.master-data.index', 'vendors'))
            ->assertOk()
            ->assertSee('Rekening Xendit legacy')
            ->assertSee('Tidak dapat dibaca · perlu diperbarui')
            ->assertDontSee('invalid-vendor-account-ciphertext');

        $this->get(route('admin.master-data.edit', ['vendors', $vendor->id]))
            ->assertOk()
            ->assertSee('name="xendit_account_number"', false)
            ->assertSee('Nomor rekening legacy tersimpan tidak dapat dibaca')
            ->assertDontSee('invalid-vendor-account-ciphertext');

        $this->put(route('admin.master-data.update', ['vendors', $vendor->id]), [
            'name' => 'Vendor Rekening Legacy Rusak',
            'xendit_account_number' => '001234567890',
        ])->assertRedirect(route('admin.master-data.index', 'vendors'));

        $updatedVendor = $vendor->fresh();
        $this->assertSame('readable', $updatedVendor->xenditAccountNumberData()['status']);
        $this->assertSame('001234567890', $updatedVendor->xenditAccountNumberData()['value']);
        $this->assertNotSame(
            '001234567890',
            DB::table('vendors')->where('id', $vendor->id)->value('xendit_account_number'),
        );
        $this->assertArrayNotHasKey('xendit_account_number', $updatedVendor->toArray());

        $audit = AuditLog::query()
            ->where('event', 'master_data.updated')
            ->where('subject_id', $vendor->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue($audit->properties['after']['xendit_account_number_updated']);
        $this->assertStringNotContainsString('001234567890', json_encode($audit->properties));
        $this->assertStringNotContainsString('invalid-vendor-account-ciphertext', json_encode($audit->properties));
    }

    public function test_deleting_vendor_does_not_store_account_number_or_ciphertext_in_audit_log(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $vendor = Vendor::create([
            'name' => 'Vendor Audit Hapus',
            'is_active' => true,
            'xendit_account_number' => '001234567890',
        ]);
        $ciphertext = DB::table('vendors')
            ->where('id', $vendor->id)
            ->value('xendit_account_number');

        $this->assertNotSame('001234567890', $ciphertext);

        $this->actingAs($administrator, 'admin')
            ->delete(route('admin.master-data.destroy', ['vendors', $vendor->id]))
            ->assertRedirect(route('admin.master-data.index', 'vendors'));

        $this->assertDatabaseMissing('vendors', ['id' => $vendor->id]);
        $audit = AuditLog::query()
            ->where('event', 'master_data.deleted')
            ->where('subject_id', $vendor->id)
            ->latest('id')
            ->firstOrFail();
        $properties = json_encode($audit->properties);

        $this->assertSame('vendors', $audit->properties['resource']);
        $this->assertArrayNotHasKey('xendit_account_number', $audit->properties['values']);
        $this->assertStringNotContainsString('001234567890', $properties);
        $this->assertStringNotContainsString((string) $ciphertext, $properties);
    }

    public function test_admin_and_operational_accounts_can_be_logged_in_in_separate_tabs(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'password' => 'Admin-password-123',
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.admin_login',
            'user_id' => $administrator->id,
        ]);
        $this->get(route('admin.dashboard'))->assertOk();

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($administrator, 'admin');
        $this->assertAuthenticatedAs($operator, 'web');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login',
            'user_id' => $operator->id,
        ]);
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false);

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
        $this->assertAuthenticatedAs($operator, 'web');
        $this->get(route('dashboard'))->assertOk();

        $this->post(route('admin.login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'))->assertRedirect(route('guest.login'));

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($administrator, 'admin');
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_operational_and_weighing_accounts_keep_separate_tab_authentication_contexts(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);
        $weigher = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
            'password' => 'Weigher-password-123',
        ]);

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee($operator->name);

        $loginPage = $this->get(route('guest.login'))
            ->assertOk()
            ->assertSee('Login ke sistem');

        preg_match('/<form method="POST" action="([^"]+)"/', $loginPage->getContent(), $matches);
        $this->assertArrayHasKey(1, $matches);
        $loginAction = html_entity_decode($matches[1]);
        preg_match('/<input type="hidden" name="context" value="([^"]+)"/', $loginPage->getContent(), $contextMatches);
        $this->assertArrayHasKey(1, $contextMatches);
        $context = $contextMatches[1];
        $this->assertStringStartsWith('w', $context);

        $this->withHeader('X-Tab-Auth-Context', $context);
        $this->post($loginAction, [
            'email' => $weigher->email,
            'password' => 'Weigher-password-123',
            'context' => $context,
        ])->assertRedirect(route('dashboard', ['context' => $context]));

        $staleTabContext = 'w00000000-0000-4000-8000-000000000001';
        $this->get(route('dashboard', ['context' => $staleTabContext]))
            ->assertOk()
            ->assertSee('Petugas Timbang')
            ->assertSee($weigher->name)
            ->assertDontSee('context=');

        $this->flushHeaders()
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Petugas Operasional')
            ->assertSee($operator->name)
            ->assertDontSee('Lihat website publik')
            ->assertDontSee('href="'.route('guest.home').'"', false)
            ->assertDontSee($weigher->name);
    }

    public function test_authenticated_staff_can_open_a_fresh_login_context_without_replacing_the_current_account(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('guest.login'))
            ->assertOk()
            ->assertSee('Login ke sistem');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Petugas Operasional')
            ->assertSee($operator->name);
    }

    public function test_three_staff_login_contexts_survive_redirects_and_refreshes_independently(): void
    {
        $staffAccounts = [
            [Role::Operational, 'Operator-password-123'],
            [Role::Weighing, 'Weigher-password-123'],
            [Role::Supervisor, 'Supervisor-password-123'],
        ];
        $tabContexts = [];

        foreach ($staffAccounts as [$role, $password]) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'password' => $password,
            ]);

            $loginPage = $this->get(route('guest.login'))->assertOk();
            preg_match('/<form method="POST" action="([^"]+)"/', $loginPage->getContent(), $actionMatches);
            preg_match('/<input type="hidden" name="context" value="([^"]+)"/', $loginPage->getContent(), $contextMatches);
            $this->assertArrayHasKey(1, $actionMatches);
            $this->assertArrayHasKey(1, $contextMatches);
            $context = $contextMatches[1];

            $this->withHeader('X-Tab-Auth-Context', $context)
                ->post(html_entity_decode($actionMatches[1]), [
                    'email' => $user->email,
                    'password' => $password,
                    'context' => $context,
                ])
                ->assertRedirect(route('dashboard', ['context' => $context]));

            $tabContexts[] = [$user, $context];
        }

        foreach ($tabContexts as [$user, $context]) {
            $this->flushHeaders()
                ->get(route('dashboard', ['context' => $context]))
                ->assertOk()
                ->assertSee($user->role->label())
                ->assertSee($user->name);
        }
    }

    public function test_public_homepage_clears_legacy_staff_sessions_and_offers_same_tab_login(): void
    {
        foreach ([Role::Operational, Role::Weighing, Role::Supervisor] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'password' => 'Staff-password-123',
            ]);

            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'Staff-password-123',
            ])->assertRedirect(route('dashboard'));

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee($user->name);

            $this->get(route('guest.home'))
                ->assertOk()
                ->assertSee('href="'.route('guest.login').'" data-new-auth-context>Login</a>', false)
                ->assertDontSee('target="_blank"', false)
                ->assertDontSee('Ruang kerja')
                ->assertSee('data-new-auth-context', false)
                ->assertDontSee('href="'.route('admin.dashboard').'"', false);

            $this->assertGuest('web');

            $this->get(route('admin.dashboard'))
                ->assertRedirect(route('admin.login'));
        }
    }

    public function test_public_pages_ignore_a_stale_tab_context(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $loginPage = $this->get(route('guest.login'))->assertOk();
        preg_match('/<form method="POST" action="([^"]+)"/', $loginPage->getContent(), $matches);
        $this->assertArrayHasKey(1, $matches);
        preg_match('/<input type="hidden" name="context" value="([^"]+)"/', $loginPage->getContent(), $contextMatches);
        $this->assertArrayHasKey(1, $contextMatches);
        $context = $contextMatches[1];

        $this->withHeader('X-Tab-Auth-Context', $context);
        $this->post(html_entity_decode($matches[1]), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
            'context' => $context,
        ])->assertRedirect(route('dashboard', ['context' => $context]));

        $this->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Ruang kerja');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee($operator->name)
            ->assertDontSee('context=');
    }

    public function test_session_cookie_is_configured_to_expire_when_the_browser_closes(): void
    {
        $this->assertTrue(config('session.expire_on_close'));
    }

    public function test_non_admin_login_ignores_a_stored_admin_intended_url(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $this->withSession(['url.intended' => route('admin.dashboard')])
            ->post(route('login.store'), [
                'email' => $operator->email,
                'password' => 'Operator-password-123',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionMissing('url.intended');

        $this->assertAuthenticatedAs($operator, 'web');
        $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard internal');
    }

    public function test_non_admin_on_admin_guard_cannot_access_admin_routes_or_see_workspace_link(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'admin')
            ->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Ruang kerja');

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_legacy_admin_web_session_can_open_user_login_without_losing_admin_session(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'password' => 'Admin-password-123',
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
        ])->assertRedirect(route('admin.dashboard'));
        Auth::guard('web')->login($administrator);

        $this->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Ruang kerja');

        $this->get(route('guest.login'))
            ->assertOk()
            ->assertSee('Login ke sistem');

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($administrator, 'admin');

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($administrator, 'admin');
        $this->assertAuthenticatedAs($operator, 'web');
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_user_can_open_only_modules_granted_to_their_account(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $this->applyCustomPermissions($operator, ['transactions.view']);

        $this->actingAs($operator)
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Pengangkutan')
            ->assertDontSee('MASTER DATA');

        $this->get(route('transactions.create'))->assertForbidden();
        $this->get(route('operasional.master-data-proposals.index'))->assertForbidden();
        $this->get(route('reports.index'))->assertForbidden();
    }

    public function test_reports_view_does_not_grant_transport_list_or_detail_access(): void
    {
        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);
        $transaction = $this->createTransportTransaction();
        $this->applyCustomPermissions($supervisor, ['dashboard.view', 'reports.view']);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Rekapitulasi')
            ->assertDontSee('href="'.route('transactions.index').'"', false);

        $this->assertTrue($supervisor->fresh()->hasPermission('reports.view'));
        $this->assertFalse($supervisor->fresh()->hasPermission('transactions.view'));
        $this->get(route('transactions.index'))->assertForbidden();
        $this->get(route('transactions.show', $transaction))->assertForbidden();
        $this->get(route('transactions.create'))->assertForbidden();
    }

    public function test_weighing_role_can_use_weighing_queue_without_transport_list_access(): void
    {
        $weigher = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $transaction = $this->createTransportTransaction();

        $this->assertTrue($weigher->hasPermission('weighing.access'));
        $this->assertFalse($weigher->hasPermission('transactions.view'));
        $this->assertFalse($weigher->hasPermission('transport.create'));
        $this->assertFalse($weigher->hasPermission('transport.update'));

        $this->actingAs($weigher, 'web')
            ->get(route('weighing.index'))
            ->assertOk()
            ->assertSee('Antrean penimbangan')
            ->assertSee('Penimbangan')
            ->assertDontSee('href="'.route('transactions.index').'"', false);

        $this->get(route('transactions.index'))->assertForbidden();
        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Progress Pengangkutan');
        $this->get(route('transactions.create'))->assertForbidden();
        $this->get(route('reports.index'))->assertForbidden();
        $this->get(route('supervisor.approvals.index'))->assertForbidden();
    }

    public function test_operational_and_supervisor_roles_keep_their_own_module_access(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index'))
            ->assertOk();
        $this->get(route('transactions.create'))->assertOk();
        $this->get(route('reports.index'))->assertOk();
        $this->get(route('weighing.index'))->assertForbidden();
        $this->get(route('supervisor.approvals.index'))->assertForbidden();

        Auth::guard('web')->logout();

        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);

        $this->actingAs($supervisor, 'web')
            ->get(route('supervisor.approvals.index'))
            ->assertOk();
        $this->get(route('reports.index'))->assertOk();
        $this->get(route('transactions.index'))->assertOk();
        $this->get(route('transactions.create'))->assertForbidden();
        $this->get(route('weighing.index'))->assertForbidden();
    }

    public function test_transport_location_search_uses_saved_master_data_locations(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create(['name' => 'PT Kawasan Uji', 'is_active' => true]);
        Location::create([
            'company_id' => $company->id,
            'name' => 'Kawasan Industri Uji',
            'location_type' => 'keduanya',
            'address' => 'Jalan Industri, Cikarang',
            'latitude' => -6.2,
            'longitude' => 107.1,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('data-location-filter="origin"', false)
            ->assertSee('data-location-filter="destination"', false)
            ->assertSee('data-location-select="origin"', false)
            ->assertSee('data-location-select="destination"', false)
            ->assertSee('Kawasan Industri Uji')
            ->assertSee('Jalan Industri, Cikarang')
            ->assertSee('Pilih lokasi dari Master Data');
    }

    public function test_admin_and_super_admin_remain_inside_the_administrator_workspace(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk();
        $this->assertTrue($administrator->hasPermission('transactions.view'));
        $this->get(route('transactions.index'))->assertRedirect(route('guest.login'));

        Auth::guard('admin')->logout();

        $superAdministrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($superAdministrator, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk();
        $this->assertTrue($superAdministrator->hasPermission('transactions.view'));
        $this->get(route('transactions.index'))->assertRedirect(route('guest.login'));
    }

    public function test_module_permissions_do_not_imply_transport_list_access(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        foreach ([
            'documents.download',
            'documents.manage',
            'documents.verify',
            'invoices.manage',
            'reports.view',
            'weighing.access',
            'weighing.record',
            'weighing.correction',
            'approvals.access',
            'verification.approve',
            'verification.reject',
            'verification.revision',
        ] as $permissionKey) {
            $this->applyCustomPermissions($user, [$permissionKey]);
            $this->assertTrue($user->fresh()->hasPermission($permissionKey), $permissionKey);
            $this->assertFalse(
                $user->fresh()->hasPermission('transactions.view'),
                "{$permissionKey} must not imply transactions.view.",
            );
        }

        $this->applyCustomPermissions($user, ['transport.create']);
        $this->assertTrue($user->fresh()->hasPermission('transactions.view'));
    }

    public function test_operational_roles_share_a_permission_driven_sidebar(): void
    {
        foreach ([Role::Operational, Role::Weighing, Role::Supervisor] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);
            $this->applyCustomPermissions($user, [
                'dashboard.view',
                'profile.view',
                'transactions.view',
                'weighing.correction',
            ]);

            $this->actingAs($user, 'web')
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Pengangkutan Limbah')
                ->assertSee('Penimbangan')
                ->assertDontSee('href="'.route('supervisor.approvals.index').'"', false)
                ->assertDontSee('href="'.route('reports.index').'"', false)
                ->assertSee('MENU AKUN');

            Auth::guard('web')->logout();
        }
    }

    public function test_report_view_permission_does_not_grant_csv_export(): void
    {
        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);
        $this->applyCustomPermissions($supervisor, [
            'dashboard.view',
            'reports.view',
            'invoices.reports',
        ]);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Rekapitulasi');

        $this->get(route('reports.export'))->assertForbidden();
        $this->get(route('reports.invoices.index'))->assertOk()->assertDontSee('Ekspor CSV');
        $this->get(route('reports.invoices.export'))->assertForbidden();
    }

    public function test_activity_log_route_is_available_only_when_the_permission_is_granted(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $this->applyCustomPermissions($operator, ['dashboard.view']);

        $this->actingAs($operator, 'web')
            ->get(route('activities.index'))
            ->assertForbidden();

        $this->applyCustomPermissions($operator, ['dashboard.view', 'activity.view']);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Riwayat Aktivitas');
        $this->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Riwayat aktivitas');
    }

    public function test_admin_activity_history_uses_clear_indonesian_labels_and_summaries(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        AuditLog::create([
            'user_id' => $administrator->id,
            'event' => 'auth.admin_login',
        ]);
        AuditLog::create([
            'user_id' => $administrator->id,
            'event' => 'master_data.created',
            'properties' => [
                'resource' => 'vendors',
                'values' => ['name' => 'Vendor Contoh'],
            ],
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.activities.index'))
            ->assertOk()
            ->assertSee('Masuk ke panel Admin')
            ->assertSee('Data baru ditambahkan')
            ->assertSee('Jenis data: Vendor')
            ->assertSee('Nama: Vendor Contoh')
            ->assertDontSee('auth.admin_login')
            ->assertDontSee('"resource"');
    }

    public function test_users_without_any_module_permission_cannot_open_the_internal_workspace(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $this->applyCustomPermissions($operator, []);

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_login_uses_an_authorized_module_when_dashboard_permission_is_missing(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);
        $this->applyCustomPermissions($operator, ['transactions.view']);

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
        ])->assertRedirect(route('transactions.index'));

        $this->get(route('dashboard'))->assertForbidden();
        $this->get(route('transactions.index'))->assertOk()->assertDontSee('>Dashboard</a>', false);
    }

    public function test_weigher_can_open_the_correction_queue_without_access_to_the_weighing_queue(): void
    {
        $weigher = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $this->applyCustomPermissions($weigher, ['weighing.correction']);

        $this->actingAs($weigher)
            ->get(route('weighing.index'))
            ->assertOk()
            ->assertSee('Koreksi hasil timbang')
            ->assertDontSee('Antrean penimbangan');
    }

    public function test_non_primary_administrator_role_changes_wait_for_primary_approval(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $role = AccessRole::findOrFail(Role::Weighing->value);

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view', 'transport.create'],
            ])
            ->assertRedirect();

        $this->assertFalse($role->fresh()->permissions()->where('permissions.key', 'transport.create')->exists());
        $accessChangeRequest = AdminAccessChangeRequest::query()
            ->where('target_role_key', $role->key)
            ->where('status', 'pending')
            ->firstOrFail();
        $primaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertTrue($role->fresh()->permissions()->where('permissions.key', 'transport.create')->exists());
    }

    public function test_administrator_can_grant_a_role_permission_they_hold(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $permission = AccessPermission::where('key', 'transport.create')->firstOrFail();
        $administrator->permissionOverrides()->attach($permission->id, ['is_granted' => true]);
        $administrator->clearPermissionCache();
        $role = AccessRole::findOrFail(Role::Weighing->value);

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view', 'transport.create'],
            ])
            ->assertRedirect();

        $this->assertFalse($role->fresh()->permissions()->where('permissions.key', 'transport.create')->exists());
        $accessChangeRequest = AdminAccessChangeRequest::query()
            ->where('target_role_key', $role->key)
            ->where('status', 'pending')
            ->firstOrFail();
        $primaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertTrue($role->fresh()->permissions()->where('permissions.key', 'transport.create')->exists());
    }

    public function test_admin_role_permission_requests_allow_administrator_only_permissions(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $role = AccessRole::findOrFail(Role::Admin->value);
        $deprecatedPermissions = array_map(
            static fn (Permission $permission): string => $permission->value,
            array_filter(Permission::cases(), static fn (Permission $permission): bool => $permission->isDeprecated()),
        );
        $permissionKeys = array_values(array_diff(
            $role->permissions()->pluck('permissions.key')->all(),
            $deprecatedPermissions,
            ['users.create'],
        ));

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => $permissionKeys,
            ])
            ->assertRedirect();

        $accessChangeRequest = AdminAccessChangeRequest::query()
            ->where('target_role_key', Role::Admin->value)
            ->where('status', 'pending')
            ->firstOrFail();
        $primaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertFalse($role->fresh()->permissions()->where('permissions.key', 'users.create')->exists());
    }

    public function test_super_administrator_can_grant_permissions_without_regular_admin_constraints(): void
    {
        $superAdministrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $role = AccessRole::findOrFail(Role::Weighing->value);

        $this->actingAs($superAdministrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view', 'transport.create'],
            ])
            ->assertRedirect();

        $this->assertTrue($role->fresh()->permissions()->where('permissions.key', 'transport.create')->exists());
        $this->assertTrue($superAdministrator->fresh()->canDelegatePermissions(['transport.create']));
    }

    public function test_role_permission_changes_apply_to_other_users_immediately(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $weigher = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $transportCreatePermission = AccessPermission::where('key', 'transport.create')->firstOrFail();
        $administrator->permissionOverrides()->attach($transportCreatePermission->id, ['is_granted' => true]);
        $administrator->clearPermissionCache();
        $role = AccessRole::findOrFail(Role::Weighing->value);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Hak akses role');

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view', 'transport.create'],
            ])
            ->assertRedirect();

        $this->assertTrue($weigher->fresh()->hasPermission('transport.create'));
        $this->actingAs($weigher, 'web')->get(route('transactions.create'))->assertOk();

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view'],
            ])
            ->assertRedirect();
        $this->assertFalse($weigher->fresh()->hasPermission('transport.create'));
        $this->actingAs($weigher, 'web')->get(route('transactions.create'))->assertForbidden();
    }

    public function test_permission_migration_splits_legacy_grants_without_losing_access(): void
    {
        $operationalRole = AccessRole::findOrFail(Role::Operational->value);
        $adminRole = AccessRole::findOrFail(Role::Admin->value);
        $legacyTransportPermission = AccessPermission::where('key', 'transactions.manage')->firstOrFail();
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $manageRolesPermission = AccessPermission::where('key', 'roles.manage')->firstOrFail();
        $viewRolesPermission = AccessPermission::where('key', 'roles.view')->firstOrFail();
        $viewReportsPermission = AccessPermission::where('key', 'reports.view')->firstOrFail();
        $exportReportsPermission = AccessPermission::where('key', 'reports.export')->firstOrFail();
        $viewInvoiceReportsPermission = AccessPermission::where('key', 'invoices.reports')->firstOrFail();
        $exportInvoiceReportsPermission = AccessPermission::where('key', 'invoices.reports.export')->firstOrFail();
        $activityPermission = AccessPermission::where('key', 'activity.view')->firstOrFail();

        DB::table('role_has_permissions')->insertOrIgnore([
            'role_key' => $operationalRole->key,
            'permission_id' => $legacyTransportPermission->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_has_permissions')->insertOrIgnore([
            'user_id' => $operator->id,
            'permission_id' => $legacyTransportPermission->id,
            'is_granted' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_has_permissions')
            ->where('role_key', $adminRole->key)
            ->where('permission_id', $viewRolesPermission->id)
            ->delete();
        DB::table('role_has_permissions')
            ->where('role_key', $operationalRole->key)
            ->whereIn('permission_id', [$exportReportsPermission->id, $exportInvoiceReportsPermission->id])
            ->delete();
        DB::table('permissions')
            ->where('id', $activityPermission->id)
            ->update(['is_administrator_only' => true]);

        $migration = require database_path('migrations/2026_11_03_140000_split_role_permissions_by_action.php');
        $migration->up();

        $this->assertSame(3, $operationalRole->permissions()->whereIn('permissions.key', [
            'transport.create',
            'transport.update',
            'transport.submit',
        ])->count());
        $this->assertTrue($adminRole->fresh()->permissions()->where('permissions.key', 'roles.view')->exists());
        $this->assertTrue($operationalRole->fresh()->permissions()->where('permissions.key', 'reports.export')->exists());
        $this->assertTrue($operationalRole->fresh()->permissions()->where('permissions.key', 'invoices.reports.export')->exists());
        $this->assertFalse($operationalRole->fresh()->permissions()->where('permissions.key', 'transactions.manage')->exists());
        $this->assertTrue($operator->fresh()->hasPermission('transport.create'));
        $this->assertFalse($activityPermission->fresh()->is_administrator_only);
    }

    public function test_invoice_report_export_permission_migration_repairs_an_existing_catalog(): void
    {
        $operationalRole = AccessRole::findOrFail(Role::Operational->value);
        $legacyPermission = AccessPermission::where('key', 'invoices.reports')->firstOrFail();
        $exportPermission = AccessPermission::where('key', 'invoices.reports.export')->firstOrFail();
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);

        DB::table('role_has_permissions')
            ->where('permission_id', $exportPermission->id)
            ->delete();
        DB::table('user_has_permissions')
            ->where('permission_id', $exportPermission->id)
            ->delete();
        DB::table('permissions')->where('id', $exportPermission->id)->delete();

        DB::table('user_has_permissions')->insert([
            'user_id' => $operator->id,
            'permission_id' => $legacyPermission->id,
            'is_granted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_11_05_000000_add_invoice_report_export_permission.php');
        $migration->up();
        $migration->up();

        $exportPermission = AccessPermission::where('key', 'invoices.reports.export')->firstOrFail();

        $this->assertTrue($operationalRole->fresh()->permissions()->where('permissions.key', 'invoices.reports.export')->exists());
        $this->assertDatabaseHas('user_has_permissions', [
            'user_id' => $operator->id,
            'permission_id' => $exportPermission->id,
            'is_granted' => false,
        ]);
    }

    public function test_admin_only_permissions_cannot_be_granted_to_an_operational_role(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $role = AccessRole::findOrFail(Role::Operational->value);

        $this->actingAs($administrator, 'admin')
            ->put(route('admin.roles.update', $role), [
                'permissions' => ['dashboard.view', 'users.manage'],
            ])
            ->assertSessionHasErrors('permissions');

        $this->assertFalse($role->fresh()->permissions()->where('permissions.key', 'users.manage')->exists());
    }

    public function test_read_only_role_access_does_not_allow_permission_changes(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $role = AccessRole::findOrFail(Role::Operational->value);
        $manageRolesPermissionId = AccessPermission::where('key', 'roles.manage')->value('id');
        $administrator->permissionOverrides()->sync([
            $manageRolesPermissionId => ['is_granted' => false],
        ]);
        $administrator->clearPermissionCache();

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Hak akses role')
            ->assertDontSee('class="internal-button" type="submit">Simpan permission', false);

        $this->put(route('admin.roles.update', $role), [
            'permissions' => ['dashboard.view'],
        ])->assertForbidden();
    }

    public function test_administrator_cannot_enter_the_shared_operational_workspace(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('transactions.index'))
            ->assertRedirect(route('guest.login'));

        $this->applyCustomPermissions($administrator, ['dashboard.view', 'transport.create']);

        $this->actingAs($administrator, 'web')
            ->get(route('transactions.create'))
            ->assertForbidden();
    }

    public function test_shared_workspace_rejects_admin_role_but_remains_available_to_staff_roles(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        $this->actingAs($administrator, 'web')
            ->get(route('dashboard'))
            ->assertForbidden();

        foreach ([Role::Operational, Role::Weighing, Role::Supervisor] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $this->actingAs($user, 'web')
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Dashboard internal')
                ->assertSee('RUANG KERJA');

            Auth::guard('web')->logout();
        }
    }

    public function test_admin_shared_activity_and_profile_pages_use_the_admin_layout(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.activities.index'))
            ->assertOk()
            ->assertSee('PANEL ADMINISTRATOR')
            ->assertDontSee('href="'.route('transactions.index').'"', false);

        $this->get(route('admin.profile.show'))
            ->assertOk()
            ->assertSee('PANEL ADMINISTRATOR');

        $vendor = Vendor::create([
            'name' => 'Vendor Form Langsung',
            'is_active' => true,
        ]);

        $this->get(route('admin.master-data.index', 'vendors'))
            ->assertOk()
            ->assertSee('PANEL ADMINISTRATOR')
            ->assertSee('href="'.route('admin.master-data.create', 'vendors').'" data-open-internal-form data-inline-form-dialog="vendor-create-dialog" data-modal-title="Tambah vendor"', false)
            ->assertSee('href="'.route('admin.master-data.edit', ['vendors', $vendor->id]).'" data-open-internal-form data-inline-form-dialog="vendor-edit-'.$vendor->id.'-dialog" data-modal-title="Edit vendor"', false)
            ->assertSee('id="vendor-create-dialog" data-vendor-form-dialog', false)
            ->assertSee('id="vendor-edit-'.$vendor->id.'-dialog" data-vendor-form-dialog', false)
            ->assertSee('action="'.route('admin.master-data.store', 'vendors').'"', false)
            ->assertSee('value="Vendor Form Langsung"', false);
    }

    public function test_operational_location_proposal_form_does_not_expose_master_data_crud(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create(['name' => 'Perusahaan Tujuan Uji', 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->get(route('operasional.master-data-proposals.create'))
            ->assertOk()
            ->assertSee('proposal-locations-company_id', false)
            ->assertSee('Perusahaan Tujuan Uji')
            ->assertSee('proposal-locations-name', false)
            ->assertSee('proposal-locations-location_type', false)
            ->assertSee('proposal-locations-latitude', false)
            ->assertSee('proposal-locations-longitude', false);

        $this->get('/internal/operasional/master-data/locations')->assertNotFound();
    }

    public function test_administrator_location_form_uses_administrator_geocoding_routes(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $locationPermission = AccessPermission::where('key', 'master-data.locations.manage')->firstOrFail();
        $administrator->permissionOverrides()->attach($locationPermission->id, ['is_granted' => true]);
        $administrator->clearPermissionCache();

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.master-data.create', 'locations'))
            ->assertOk()
            ->assertSee('Pilih alamat dari peta')
            ->assertSee('data-search-url="'.route('admin.master-data.geocode.search').'"', false)
            ->assertSee('data-reverse-url="'.route('admin.master-data.geocode.reverse').'"', false);
    }

    public function test_administrator_can_manage_linked_transport_master_data_without_deleting_referenced_records(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $permissions = AccessPermission::query()
            ->whereIn('key', ['master-data.locations.manage', 'master-data.vehicles.manage'])
            ->pluck('id')
            ->mapWithKeys(fn (int $id): array => [$id => ['is_granted' => true]])
            ->all();
        $administrator->permissionOverrides()->sync($permissions);
        $administrator->clearPermissionCache();
        $vendor = Vendor::create(['name' => 'Vendor Master Data', 'is_active' => true]);

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.master-data.store', 'companies'), ['name' => 'PT Master Data'])
            ->assertRedirect(route('admin.master-data.index', 'companies'));

        $companyId = DB::table('companies')->where('name', 'PT Master Data')->value('id');
        $locationPayload = [
            'company_id' => $companyId,
            'location_type' => 'keduanya',
            'address' => 'Alamat lengkap Master Data',
        ];

        $this->post(route('admin.master-data.store', 'locations'), [
            ...$locationPayload,
            'name' => 'Lokasi Master Data Satu',
        ])->assertRedirect(route('admin.master-data.index', 'locations'));
        $this->post(route('admin.master-data.store', 'locations'), [
            ...$locationPayload,
            'name' => 'Lokasi Master Data Dua',
        ])->assertRedirect(route('admin.master-data.index', 'locations'));

        $this->post(route('admin.master-data.store', 'warehouses'), [
            'company_id' => $companyId,
            'name' => 'Gudang Master Data',
            'address' => 'Alamat gudang Master Data',
        ])->assertRedirect(route('admin.master-data.index', 'warehouses'));
        $this->post(route('admin.master-data.store', 'drivers'), [
            'vendor_id' => $vendor->id,
            'name' => 'Sopir Master Data',
            'phone' => '08123456789',
        ])->assertRedirect(route('admin.master-data.index', 'drivers'));
        $this->post(route('admin.master-data.store', 'vehicles'), [
            'vendor_id' => $vendor->id,
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'B 1234 XYZ',
        ])->assertRedirect(route('admin.master-data.index', 'vehicles'));

        $this->assertSame(
            2,
            DB::table('locations')->where('company_id', $companyId)->count(),
        );
        $this->assertDatabaseHas('warehouses', [
            'company_id' => $companyId,
            'name' => 'Gudang Master Data',
            'address' => 'Alamat gudang Master Data',
        ]);
        $this->assertDatabaseHas('drivers', [
            'vendor_id' => $vendor->id,
            'name' => 'Sopir Master Data',
            'phone' => '08123456789',
        ]);
        $this->assertDatabaseHas('vehicles', [
            'vendor_id' => $vendor->id,
            'vehicle_type' => 'Dump Truck',
            'plate_number' => 'B 1234 XYZ',
        ]);

        $warehouseId = DB::table('warehouses')->where('name', 'Gudang Master Data')->value('id');
        $this->put(route('admin.master-data.update', ['warehouses', $warehouseId]), [
            'company_id' => $companyId,
            'name' => 'Gudang Master Data Diperbarui',
            'address' => 'Alamat gudang diperbarui',
        ])->assertRedirect(route('admin.master-data.index', 'warehouses'));
        $this->patch(route('admin.master-data.status', ['warehouses', $warehouseId]))
            ->assertRedirect();
        $this->assertDatabaseHas('warehouses', [
            'id' => $warehouseId,
            'is_active' => false,
        ]);

        $this->delete(route('admin.master-data.destroy', ['companies', $companyId]))
            ->assertSessionHasErrors('master_data');
        $this->delete(route('admin.master-data.destroy', ['warehouses', $warehouseId]))
            ->assertRedirect(route('admin.master-data.index', 'warehouses'));
        $this->assertDatabaseMissing('warehouses', ['id' => $warehouseId]);
    }

    public function test_location_submission_is_stored_as_a_proposal_until_admin_processing(): void
    {
        User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create(['name' => 'Perusahaan Tujuan Uji', 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'locations',
                'type' => 'add',
                'proposed_data' => [
                    'company_id' => $company->id,
                    'name' => 'Lokasi Tujuan Uji',
                    'location_type' => 'tujuan',
                    'address' => 'Jalan Contoh, Jakarta',
                    'latitude' => '-6.2000000',
                    'longitude' => '106.8000000',
                ],
                'reason' => 'Lokasi tujuan belum tersedia untuk pengajuan pengangkutan.',
            ])
            ->assertRedirect(route('operasional.master-data-proposals.index'));

        $this->assertDatabaseHas('master_data_proposals', [
            'submitted_by' => $operator->id,
            'category' => 'locations',
            'type' => 'add',
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('locations', ['name' => 'Lokasi Tujuan Uji']);
    }

    public function test_location_rejects_coordinates_outside_valid_ranges(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create(['name' => 'Perusahaan Koordinat Uji', 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->from(route('operasional.master-data-proposals.create'))
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'locations',
                'type' => 'add',
                'proposed_data' => [
                    'company_id' => $company->id,
                    'name' => 'Lokasi Tidak Valid',
                    'location_type' => 'tujuan',
                    'address' => 'Alamat Uji',
                    'latitude' => '91',
                    'longitude' => '181',
                ],
                'reason' => 'Lokasi ini harus ditinjau sebelum digunakan.',
            ])
            ->assertSessionHasErrors(['proposed_data.latitude', 'proposed_data.longitude']);

        $this->assertDatabaseMissing('master_data_proposals', ['category' => 'locations']);
    }

    public function test_location_requires_both_coordinates_when_a_point_is_partially_submitted(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $company = Company::query()->create(['name' => 'Perusahaan Titik Uji', 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->from(route('operasional.master-data-proposals.create'))
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'locations',
                'type' => 'add',
                'proposed_data' => [
                    'company_id' => $company->id,
                    'name' => 'Lokasi Titik Parsial',
                    'location_type' => 'tujuan',
                    'address' => 'Alamat Uji',
                    'latitude' => '-6.2',
                    'longitude' => '',
                ],
                'reason' => 'Lokasi ini memerlukan verifikasi koordinat.',
            ])
            ->assertSessionHasErrors('proposed_data.longitude');

        $this->assertDatabaseMissing('master_data_proposals', ['category' => 'locations']);
    }

    public function test_geocoding_search_returns_indonesian_suggestions_after_one_character(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $query = 'k';
        Cache::store('file')->forget('location-geocoding:photon-id-v1:search:'.hash('sha256', $query));
        Http::fake([
            'photon.komoot.io/api*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [106.8, -6.2]],
                    'properties' => [
                        'name' => 'Kawasan Industri Jababeka',
                        'street' => 'Jalan Industri',
                        'city' => 'Cikarang',
                        'state' => 'Jawa Barat',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ], [
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [103.8, 1.4]],
                    'properties' => [
                        'name' => 'Lokasi di luar Indonesia',
                        'country' => 'Malaysia',
                        'countrycode' => 'MY',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $query]))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.label', 'Kawasan Industri Jababeka')
            ->assertJsonPath('results.0.name', 'Kawasan Industri Jababeka')
            ->assertJsonPath('results.0.address', 'Jalan Industri, Cikarang, Jawa Barat, Indonesia')
            ->assertJsonPath('results.0.country_code', 'ID')
            ->assertJsonPath('results.0.latitude', -6.2)
            ->assertJsonPath('results.0.longitude', 106.8);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/api')
            && str_contains($request->url(), 'q=k'));
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'lang=default'));
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'countrycode=ID'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader(
            'User-Agent',
            config('app.name').' location picker ('.config('app.url').')',
        ));
    }

    public function test_geocoding_search_preserves_a_full_address_entered_by_the_user(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $address = 'Jk. Arteri Interchange, Jl. Akses Tol Karawang Bar. No.Kav. B, Sukamakmur, Telukjambe Timur, Karawang, Jawa Barat 41360';
        Cache::store('file')->forget('location-geocoding:photon-id-v1:search:'.hash('sha256', mb_strtolower($address)));
        Http::fake([
            'photon.komoot.io/api*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [107.2, -6.3]],
                    'properties' => [
                        'name' => 'Kawasan Industri',
                        'postcode' => '41360',
                        'city' => 'Karawang',
                        'state' => 'Jawa Barat',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $address]))
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Kawasan Industri')
            ->assertJsonPath('results.0.address', $address);
    }

    public function test_geocoding_search_reverse_geocodes_valid_coordinate_queries(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        RateLimiter::clear('wastera-nominatim-reverse-geocoding');
        $latitude = -6.2 - fake()->randomFloat(5, 0.00001, 0.9);
        $longitude = 106.8 + fake()->randomFloat(5, 0.00001, 0.9);
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
                    'properties' => [
                        'name' => 'Lokasi Contoh',
                        'street' => 'Jalan Contoh',
                        'city' => 'Jakarta',
                        'state' => 'DKI Jakarta',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => sprintf('(%s; %s)', $latitude, $longitude)]))
            ->assertOk()
            ->assertJsonPath('results.0.label', 'Jalan Contoh, Jakarta, DKI Jakarta, Indonesia')
            ->assertJsonPath('results.0.name', 'Lokasi Contoh')
            ->assertJsonPath('results.0.address', 'Jalan Contoh, Jakarta, DKI Jakarta, Indonesia')
            ->assertJsonPath('results.0.country_code', 'ID')
            ->assertJsonPath('results.0.latitude', round($latitude, 7))
            ->assertJsonPath('results.0.longitude', round($longitude, 7));

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse')
            && str_contains($request->url(), 'lat='.round($latitude, 7))
            && str_contains($request->url(), 'lon='.round($longitude, 7)));
    }

    public function test_geocoding_search_uses_coordinates_embedded_in_a_google_maps_link(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $latitude = -6.21;
        $longitude = 106.81;
        $viewportLatitude = -6.18;
        $viewportLongitude = 106.78;
        foreach ([[$latitude, $longitude], [$viewportLatitude, $viewportLongitude]] as [$cachedLatitude, $cachedLongitude]) {
            Cache::store('file')->forget('location-geocoding:photon-id-v1:reverse-detailed-v1:'.hash(
                'sha256',
                rtrim((string) config('services.location_geocoding.reverse_url'), '/').':'
                    .number_format($cachedLatitude, 7, '.', '').','.number_format($cachedLongitude, 7, '.', ''),
            ));
            Cache::store('file')->forget('location-geocoding:photon-id-v1:reverse:'.hash(
                'sha256',
                number_format($cachedLatitude, 7, '.', '').','.number_format($cachedLongitude, 7, '.', ''),
            ));
        }
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
                    'properties' => [
                        'name' => 'Lokasi Google Maps',
                        'street' => 'Jalan Contoh',
                        'city' => 'Jakarta',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $placeName = rawurlencode(str_repeat('Lokasi Industri ', 12));
        $mapsLink = "https://www.google.com/maps/place/{$placeName}/@{$viewportLatitude},{$viewportLongitude},17z/data=!3m1!4b1!3d{$latitude}!4d{$longitude}";

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $mapsLink]))
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Lokasi Google Maps')
            ->assertJsonPath('results.0.latitude', $latitude)
            ->assertJsonPath('results.0.longitude', $longitude);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse')
            && str_contains($request->url(), 'lat='.$latitude)
            && str_contains($request->url(), 'lon='.$longitude));
    }

    public function test_geocoding_search_can_resolve_a_google_maps_short_link(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $latitude = -6.22;
        $longitude = 106.82;
        $viewportLatitude = -6.19;
        $viewportLongitude = 106.79;
        $shortLink = 'https://maps.app.goo.gl/'.fake()->regexify('[A-Za-z0-9]{12}');
        foreach ([[$latitude, $longitude], [$viewportLatitude, $viewportLongitude]] as [$cachedLatitude, $cachedLongitude]) {
            Cache::store('file')->forget('location-geocoding:photon-id-v1:reverse-detailed-v1:'.hash(
                'sha256',
                rtrim((string) config('services.location_geocoding.reverse_url'), '/').':'
                    .number_format($cachedLatitude, 7, '.', '').','.number_format($cachedLongitude, 7, '.', ''),
            ));
            Cache::store('file')->forget('location-geocoding:photon-id-v1:reverse:'.hash(
                'sha256',
                number_format($cachedLatitude, 7, '.', '').','.number_format($cachedLongitude, 7, '.', ''),
            ));
        }
        Cache::store('file')->forget('location-geocoding:photon-id-v1:google-maps-link:'.hash('sha256', $shortLink));
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => "https://www.google.com/maps/place/Lokasi+Bagikan/@{$viewportLatitude},{$viewportLongitude},17z/data=!3m1!4b1!3d{$latitude}!4d{$longitude}",
            ]),
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
                    'properties' => [
                        'name' => 'Lokasi Bagikan',
                        'street' => 'Jalan Bagikan',
                        'city' => 'Jakarta',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $shortLink]))
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Lokasi Bagikan')
            ->assertJsonPath('results.0.latitude', $latitude)
            ->assertJsonPath('results.0.longitude', $longitude);

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), $shortLink));
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse')
            && str_contains($request->url(), 'lat='.$latitude)
            && str_contains($request->url(), 'lon='.$longitude));
    }

    public function test_geocoding_search_rejects_google_maps_short_links_redirecting_outside_google(): void
    {
        $shortLink = 'https://maps.app.goo.gl/'.fake()->regexify('[A-Za-z0-9]{12}');
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => 'https://example.com/redirect',
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $shortLink]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Link Google Maps mengarah ke alamat yang tidak didukung.');

        Http::assertSentCount(1);
    }

    public function test_geocoding_search_uses_the_place_name_from_a_google_maps_search_link(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $query = 'Kawasan Industri Jababeka '.fake()->uuid();
        $mapsLink = 'https://www.google.com/maps/search/'.rawurlencode($query).'/@-6.19,106.79,17z?api=1';
        Http::fake([
            'photon.komoot.io/api*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [106.8, -6.2]],
                    'properties' => [
                        'name' => 'Kawasan Industri Jababeka',
                        'city' => 'Cikarang',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $mapsLink]))
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Kawasan Industri Jababeka');

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/api')
            && str_contains(urldecode($request->url()), 'q='.$query)
            && str_contains($request->url(), 'countrycode=ID'));
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse'));
    }

    public function test_geocoding_search_rejects_coordinates_that_cannot_be_confirmed_in_indonesia(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $latitude = -6.2 - fake()->randomFloat(5, 0.00001, 0.9);
        $longitude = 106.8 + fake()->randomFloat(5, 0.00001, 0.9);
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response(['features' => []], 200),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => $latitude.', '.$longitude]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Lokasi tidak ditemukan di Indonesia.');

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse'));
    }

    public function test_geocoding_search_caches_photon_suggestions(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        $query = 'Cache suggestion '.fake()->uuid();
        Http::fake([
            'photon.komoot.io/api*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [106.8, -6.2]],
                    'properties' => ['name' => 'Lokasi Tersimpan', 'city' => 'Jakarta', 'countrycode' => 'ID'],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $url = route('operasional.master-data.geocode.search', ['q' => $query]);

        $this->actingAs($operator, 'web')
            ->getJson($url)
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Lokasi Tersimpan');

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('results.0.name', 'Lokasi Tersimpan');

        Http::assertSentCount(1);
    }

    public function test_geocoding_search_rejects_out_of_range_coordinate_queries_without_calling_the_provider(): void
    {
        Http::fake();
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => '91, 181']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Koordinat tidak valid. Gunakan format latitude, longitude, misalnya -6.200000, 106.816666.');

        Http::assertNothingSent();
    }

    public function test_reverse_geocoding_returns_an_address_for_a_valid_point(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        RateLimiter::clear('wastera-nominatim-reverse-geocoding');
        $latitude = -6.2 - fake()->randomFloat(5, 0.00001, 0.9);
        $longitude = 106.8 + fake()->randomFloat(5, 0.00001, 0.9);
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
                    'properties' => [
                        'name' => 'Lokasi Reverse',
                        'street' => 'Jalan Contoh',
                        'city' => 'Jakarta',
                        'state' => 'DKI Jakarta',
                        'country' => 'Indonesia',
                        'countrycode' => 'ID',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.reverse', [
                'latitude' => (string) $latitude,
                'longitude' => (string) $longitude,
            ]))
            ->assertOk()
            ->assertJsonPath('label', 'Jalan Contoh, Jakarta, DKI Jakarta, Indonesia')
            ->assertJsonPath('name', 'Lokasi Reverse')
            ->assertJsonPath('address', 'Jalan Contoh, Jakarta, DKI Jakarta, Indonesia')
            ->assertJsonPath('country_code', 'ID');

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'lang=default'));
    }

    public function test_reverse_geocoding_returns_the_detailed_openstreetmap_address(): void
    {
        RateLimiter::clear('wastera-nominatim-reverse-geocoding');
        $latitude = -6.31;
        $longitude = 107.21;
        Cache::store('file')->forget('location-geocoding:photon-id-v1:reverse-detailed-v1:'.hash(
            'sha256',
            rtrim((string) config('services.location_geocoding.reverse_url'), '/').':'
                .number_format($latitude, 7, '.', '').','.number_format($longitude, 7, '.', ''),
        ));
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'name' => 'Jk. Arteri Interchange',
                'address' => [
                    'name' => 'Jk. Arteri Interchange',
                    'house_number' => 'No.Kav. B',
                    'road' => 'Jl. Akses Tol Karawang Bar.',
                    'neighbourhood' => 'Jk. Arteri Interchange',
                    'suburb' => 'Sukamakmur',
                    'city_district' => 'Telukjambe Timur',
                    'city' => 'Karawang',
                    'state' => 'Jawa Barat',
                    'postcode' => '41360',
                    'country' => 'Indonesia',
                    'country_code' => 'id',
                ],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $expectedAddress = 'Jk. Arteri Interchange, Jl. Akses Tol Karawang Bar. No.Kav. B, Sukamakmur, Telukjambe Timur, Karawang, Jawa Barat 41360, Indonesia';

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.reverse', [
                'latitude' => (string) $latitude,
                'longitude' => (string) $longitude,
            ]))
            ->assertOk()
            ->assertJsonPath('name', 'Jk. Arteri Interchange')
            ->assertJsonPath('address', $expectedAddress)
            ->assertJsonPath('label', $expectedAddress)
            ->assertJsonPath('country_code', 'ID')
            ->assertJsonPath('detail_warning', null);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'nominatim.openstreetmap.org/reverse')
            && str_contains($request->url(), 'zoom=18')
            && str_contains($request->url(), 'addressdetails=1')
            && $request->hasHeader('User-Agent', config('app.name').' reverse geocoding ('.config('app.url').')'));
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'photon.komoot.io/reverse'));
    }

    public function test_detailed_reverse_geocoding_is_cached_and_respects_the_public_provider_rate_limit(): void
    {
        $this->travelTo(now()->startOfSecond());

        RateLimiter::clear('wastera-nominatim-reverse-geocoding');
        $firstLatitude = -6.1 - random_int(0, 3_000_000) / 10_000_000;
        $firstLongitude = 107.1 + random_int(0, 3_000_000) / 10_000_000;
        $secondLatitude = $firstLatitude + 0.001;
        $secondLongitude = $firstLongitude + 0.001;
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'address' => [
                    'road' => 'Jalan Uji',
                    'city' => 'Jakarta',
                    'state' => 'DKI Jakarta',
                    'country' => 'Indonesia',
                    'country_code' => 'id',
                ],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $firstUrl = route('operasional.master-data.geocode.reverse', [
            'latitude' => number_format($firstLatitude, 7, '.', ''),
            'longitude' => number_format($firstLongitude, 7, '.', ''),
        ]);
        $this->actingAs($operator, 'web')
            ->getJson($firstUrl)
            ->assertOk()
            ->assertJsonPath('address', 'Jalan Uji, Jakarta, DKI Jakarta, Indonesia');

        $this->getJson($firstUrl)
            ->assertOk()
            ->assertJsonPath('address', 'Jalan Uji, Jakarta, DKI Jakarta, Indonesia');

        $this->getJson(route('operasional.master-data.geocode.reverse', [
            'latitude' => number_format($secondLatitude, 7, '.', ''),
            'longitude' => number_format($secondLongitude, 7, '.', ''),
        ]))
            ->assertTooManyRequests()
            ->assertJsonPath('retry_after', fn (mixed $value): bool => is_int($value) && $value > 0);

        Http::assertSentCount(1);
    }

    public function test_reverse_geocoding_rejects_points_outside_indonesia(): void
    {
        RateLimiter::clear('wastera-photon-geocoding');
        RateLimiter::clear('wastera-nominatim-reverse-geocoding');
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([], 404),
            'photon.komoot.io/reverse*' => Http::response([
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [103.8, 1.4]],
                    'properties' => [
                        'name' => 'Lokasi di luar Indonesia',
                        'country' => 'Malaysia',
                        'countrycode' => 'MY',
                    ],
                ]],
            ]),
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->getJson(route('operasional.master-data.geocode.reverse', [
                'latitude' => '1.4',
                'longitude' => '103.8',
            ]))
            ->assertNotFound()
            ->assertJsonPath('message', 'Lokasi tidak ditemukan di Indonesia. Pilih titik di dalam wilayah Indonesia.');
    }

    public function test_only_operational_users_with_proposal_permission_can_use_geocoding_routes(): void
    {
        Http::fake();
        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);

        $this->actingAs($supervisor, 'web')
            ->getJson(route('operasional.master-data.geocode.search', ['q' => 'Jakarta']))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    /**
     * @param  list<string>  $permissionKeys
     */
    private function applyCustomPermissions(User $user, array $permissionKeys): void
    {
        $overrides = [];

        foreach (AccessPermission::where('is_administrator_only', false)->get(['id', 'key']) as $permission) {
            $overrides[$permission->id] = [
                'is_granted' => in_array($permission->key, $permissionKeys, true),
            ];
        }

        $user->permissionOverrides()->sync($overrides);
        $user->clearPermissionCache();
    }

    private function createTransportTransaction(): TransportTransaction
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $vendor = Vendor::create(['name' => 'Vendor Uji', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'TEST-001',
            'is_active' => true,
        ]);
        $wasteType = WasteType::create([
            'name' => 'Jenis Uji',
            'code' => 'TEST',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $origin = Location::create([
            'name' => 'Lokasi Asal Uji',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::create([
            'name' => 'Lokasi Tujuan Uji',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);

        return app(TransportWorkflow::class)->createTransaction([
            'scheduled_at' => now()->addHour(),
            'iml_number' => '55000102',
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'document_tonnage' => '900.000',
            'notes' => null,
        ], $operator);
    }
}
