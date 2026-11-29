<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\AdminAccessChangeRequest;
use App\Models\User;
use App\Support\AdminPermissionModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_admin_can_create_an_admin_with_only_selected_modules(): void
    {
        $superAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.admins.store'), [
                'name' => 'Admin Terbatas',
                'email' => 'restricted-admin@example.test',
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'modules' => ['digital-education', 'vendors'],
            ])
            ->assertRedirect(route('admin.admins.index'));

        $admin = User::where('email', 'restricted-admin@example.test')->firstOrFail();

        $this->assertSame(Role::Admin, $admin->role);
        $this->assertFalse($admin->is_super_admin);
        $this->assertTrue($admin->hasPermission('dashboard.view'));
        $this->assertTrue($admin->hasPermission('digital-education.manage'));
        $this->assertTrue($admin->hasPermission('master-data.vendors.manage'));
        $this->assertFalse($admin->hasPermission('master-data.vehicles.manage'));
    }

    public function test_secondary_admin_cannot_manage_the_primary_admin(): void
    {
        $regularAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
            'is_primary_admin' => false,
        ]);
        $primaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $permission = AccessPermission::where('key', 'admins.manage')->firstOrFail();
        $regularAdmin->permissionOverrides()->attach($permission->id, ['is_granted' => true]);
        $regularAdmin->clearPermissionCache();

        $this->actingAs($regularAdmin, 'admin')
            ->put(route('admin.admins.update', $primaryAdmin), [
                'name' => $primaryAdmin->name,
                'email' => $primaryAdmin->email,
                'is_active' => '1',
                'is_super_admin' => '0',
                'modules' => ['digital-education'],
            ])
            ->assertForbidden();

        $this->assertTrue($primaryAdmin->fresh()->is_super_admin);
    }

    public function test_secondary_admin_changes_to_another_admin_wait_for_primary_approval(): void
    {
        $regularAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $targetAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $manageAdminsPermission = AccessPermission::where('key', 'admins.manage')->firstOrFail();
        $regularAdmin->permissionOverrides()->attach($manageAdminsPermission->id, ['is_granted' => true]);
        $regularAdmin->clearPermissionCache();

        $this->actingAs($regularAdmin, 'admin')
            ->put(route('admin.admins.update', $targetAdmin), [
                'name' => $targetAdmin->name,
                'email' => $targetAdmin->email,
                'is_active' => '1',
                'modules' => ['digital-education', 'vendors'],
            ])
            ->assertRedirect(route('admin.admins.index'));

        $this->assertFalse($targetAdmin->fresh()->hasPermission('digital-education.manage'));
        $this->assertDatabaseHas('admin_access_change_requests', [
            'target_user_id' => $targetAdmin->id,
            'status' => 'pending',
        ]);

        $primaryAdmin = $this->createPrimaryAdmin();
        $accessChangeRequest = AdminAccessChangeRequest::query()->where('target_user_id', $targetAdmin->id)->firstOrFail();

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertTrue($targetAdmin->fresh()->hasPermission('digital-education.manage'));
        $this->assertTrue($targetAdmin->fresh()->hasPermission('master-data.vendors.manage'));
        $this->assertFalse($targetAdmin->fresh()->hasPermission('master-data.vehicles.manage'));
    }

    public function test_secondary_admin_promotion_requires_primary_approval(): void
    {
        $regularAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $manageAdminsPermission = AccessPermission::where('key', 'admins.manage')->firstOrFail();
        $regularAdmin->permissionOverrides()->attach($manageAdminsPermission->id, ['is_granted' => true]);
        $regularAdmin->clearPermissionCache();

        $this->actingAs($regularAdmin, 'admin')
            ->put(route('admin.admins.update', $regularAdmin), [
                'name' => $regularAdmin->name,
                'email' => $regularAdmin->email,
                'is_active' => '1',
                'is_super_admin' => '1',
                'modules' => AdminPermissionModules::moduleKeys(),
            ])
            ->assertRedirect(route('admin.admins.index'));

        $this->assertFalse($regularAdmin->fresh()->hasPermission('transport.create'));
        $this->assertFalse($regularAdmin->fresh()->is_super_admin);
        $this->assertDatabaseHas('admin_access_change_requests', [
            'target_user_id' => $regularAdmin->id,
            'status' => 'pending',
        ]);

        $primaryAdmin = $this->createPrimaryAdmin();
        $accessChangeRequest = AdminAccessChangeRequest::query()
            ->where('target_user_id', $regularAdmin->id)
            ->firstOrFail();

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertTrue($regularAdmin->fresh()->is_super_admin);
    }

    public function test_non_primary_admin_creates_an_inactive_admin_pending_approval(): void
    {
        $regularAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $manageAdminsPermission = AccessPermission::where('key', 'admins.manage')->firstOrFail();
        $regularAdmin->permissionOverrides()->attach($manageAdminsPermission->id, ['is_granted' => true]);
        $regularAdmin->clearPermissionCache();

        $this->actingAs($regularAdmin, 'admin')
            ->post(route('admin.admins.store'), [
                'name' => 'Admin Pelaporan',
                'email' => 'reporting-admin@example.test',
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'modules' => ['digital-education'],
            ])
            ->assertRedirect(route('admin.admins.index'));

        $targetAdmin = User::where('email', 'reporting-admin@example.test')->firstOrFail();
        $this->assertFalse($targetAdmin->is_active);
        $this->assertFalse($targetAdmin->hasPermission('digital-education.manage'));
        $this->assertDatabaseHas('admin_access_change_requests', [
            'target_user_id' => $targetAdmin->id,
            'status' => 'pending',
        ]);
    }

    public function test_primary_admin_can_promote_and_later_demote_a_secondary_admin(): void
    {
        $superAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $targetAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->put(route('admin.admins.update', $targetAdmin), [
                'name' => $targetAdmin->name,
                'email' => $targetAdmin->email,
                'is_active' => '1',
                'is_super_admin' => '1',
                'modules' => AdminPermissionModules::moduleKeys(),
            ])
            ->assertRedirect(route('admin.admins.index'));

        $this->assertTrue($targetAdmin->fresh()->is_super_admin);

        $this->put(route('admin.admins.update', $targetAdmin), [
            'name' => $targetAdmin->name,
            'email' => $targetAdmin->email,
            'is_active' => '1',
            'is_super_admin' => '0',
            'modules' => ['digital-education'],
        ])->assertRedirect(route('admin.admins.index'));

        $this->assertFalse($targetAdmin->fresh()->is_super_admin);
        $this->assertTrue($targetAdmin->fresh()->hasPermission('digital-education.manage'));
        $this->assertFalse($targetAdmin->fresh()->hasPermission('master-data.vendors.manage'));
    }

    public function test_admin_user_management_rejects_administrator_role(): void
    {
        $superAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Admin Tidak Valid',
                'email' => 'admin-through-users@example.test',
                'role' => Role::Admin->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'permission_mode' => 'role',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'admin-through-users@example.test']);
    }

    public function test_primary_admin_cannot_be_demoted_or_limited(): void
    {
        $superAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->put(route('admin.admins.update', $superAdmin), [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'is_active' => '1',
                'is_super_admin' => '0',
                'modules' => ['digital-education'],
            ])
            ->assertRedirect(route('admin.admins.index'));

        $this->assertTrue($superAdmin->fresh()->is_super_admin);
        $this->assertTrue($superAdmin->fresh()->is_primary_admin);
        $this->assertTrue($superAdmin->fresh()->hasPermission('master-data.vehicles.manage'));
    }

    public function test_admin_form_submits_an_explicit_unchecked_primary_value(): void
    {
        $primaryAdmin = $this->createPrimaryAdmin();
        $secondaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($primaryAdmin, 'admin')
            ->get(route('admin.admins.edit', $secondaryAdmin))
            ->assertRedirect(route('admin.admins.index', ['edit' => $secondaryAdmin->getKey()]));

        $this->get(route('admin.admins.index', ['edit' => $secondaryAdmin->getKey()]))
            ->assertOk()
            ->assertSee('data-open-admin-edit-on-load', false)
            ->assertSee('name="is_super_admin" value="0"', false);
    }

    public function test_only_primary_admin_can_approve_access_requests(): void
    {
        $secondaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $manageAdminsPermission = AccessPermission::where('key', 'admins.manage')->firstOrFail();
        $secondaryAdmin->permissionOverrides()->attach($manageAdminsPermission->id, ['is_granted' => true]);
        $secondaryAdmin->clearPermissionCache();
        $accessChangeRequest = AdminAccessChangeRequest::create([
            'requested_by' => $secondaryAdmin->id,
            'target_user_id' => $secondaryAdmin->id,
            'change_type' => 'admin_access',
            'requested_changes' => [
                'modules' => ['digital-education'],
                'is_super_admin' => false,
                'is_active' => true,
            ],
            'status' => 'pending',
        ]);

        $this->actingAs($secondaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertForbidden();

        $this->assertSame('pending', $accessChangeRequest->fresh()->status);
    }

    private function createPrimaryAdmin(): User
    {
        return User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
    }
}
