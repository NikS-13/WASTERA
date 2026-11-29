<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\AdminAccessChangeRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_create_a_role_limited_account(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Petugas Timbang',
                'email' => 'weighing@example.test',
                'role' => Role::Weighing->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => [],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'weighing@example.test')->firstOrFail();

        $this->assertSame(Role::Weighing, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasPermission('dashboard.view'));
        $this->assertFalse($user->hasPermission('weighing.access'));
        $this->assertTrue(Hash::check('Password-aman-123', $user->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.created',
            'subject_id' => $user->id,
        ]);
    }

    public function test_user_status_changes_are_recorded_in_the_audit_trail(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.users.status', $operator))
            ->assertSessionHasNoErrors();

        $this->assertFalse($operator->fresh()->is_active);
        $this->assertSame(1, AuditLog::where('event', 'user.status_changed')->count());
    }

    public function test_user_update_permission_cannot_deactivate_an_account(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $deactivatePermissionId = AccessPermission::where('key', 'users.deactivate')->value('id');
        $administrator->permissionOverrides()->sync([
            $deactivatePermissionId => ['is_granted' => false],
        ]);
        $administrator->clearPermissionCache();

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.users.status', $operator))
            ->assertForbidden();

        $this->put(route('admin.users.update', $operator), [
            'name' => $operator->name,
            'email' => $operator->email,
            'role' => $operator->role->value,
            'password' => '',
            'password_confirmation' => '',
            'access_modules' => [],
            'is_active' => false,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($operator->fresh()->is_active);
    }

    public function test_non_primary_admin_user_access_changes_wait_for_primary_approval(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Operator Terbatas',
                'email' => 'limited-operator@example.test',
                'role' => Role::Operational->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => ['operational-transport'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'limited-operator@example.test')->firstOrFail();
        $this->assertFalse($user->is_active);
        $this->assertFalse($user->hasPermission('transport.create'));
        $this->assertDatabaseHas('admin_access_change_requests', [
            'target_user_id' => $user->id,
            'change_type' => 'user_access',
            'status' => 'pending',
        ]);

        $primaryAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $accessChangeRequest = AdminAccessChangeRequest::query()
            ->where('target_user_id', $user->id)
            ->firstOrFail();

        $this->actingAs($primaryAdmin, 'admin')
            ->post(route('admin.access-requests.approve', $accessChangeRequest))
            ->assertRedirect();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertTrue($user->fresh()->hasPermission('transport.create'));
    }

    public function test_administrator_can_assign_a_permission_they_hold_to_a_user(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);
        $permission = AccessPermission::where('key', 'transport.create')->firstOrFail();
        $administrator->permissionOverrides()->attach($permission->id, ['is_granted' => true]);
        $administrator->clearPermissionCache();

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Operator Terbatas',
                'email' => 'limited-operator@example.test',
                'role' => Role::Operational->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => ['operational-transport'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'limited-operator@example.test')->firstOrFail();
        $this->assertTrue($user->hasPermission('transport.create'));
        $this->assertFalse($user->hasPermission('weighing.access'));
    }

    public function test_user_management_index_renders_create_modal_and_role_grouped_access_modules(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('data-open-user-create-dialog', false)
            ->assertSee('data-user-create-dialog', false)
            ->assertSee('data-user-access-group', false)
            ->assertSee('<h3>PETUGAS OPERASIONAL</h3>', false)
            ->assertSee('<h3>PETUGAS TIMBANG</h3>', false)
            ->assertSee('<h3>SUPERVISOR</h3>', false)
            ->assertSee('<legend>MENU UTAMA</legend>', false)
            ->assertSee('<legend>PENGAJUAN DATA REFERENSI</legend>', false)
            ->assertDontSee('-MENU UTAMA-')
            ->assertDontSee('--PETUGAS OPERASIONAL--')
            ->assertSee('data-role="operasional"', false)
            ->assertSee('data-role="timbang"', false)
            ->assertDontSee('data-role="timbang" hidden', false)
            ->assertSee('data-role="supervisor"', false)
            ->assertDontSee('data-role="supervisor" hidden', false)
            ->assertSee('Pengangkutan Limbah')
            ->assertSee('Penimbangan')
            ->assertSee('Verifikasi dan Persetujuan')
            ->assertSee('Riwayat Pengajuan')
            ->assertSee('Buat Pengajuan');
    }

    public function test_user_access_modules_are_limited_to_the_selected_role(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Petugas Tidak Valid',
                'email' => 'invalid-module@example.test',
                'role' => Role::Weighing->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => ['operational-transport'],
            ])
            ->assertSessionHasErrors('access_modules');

        $this->assertDatabaseMissing('users', ['email' => 'invalid-module@example.test']);
    }

    public function test_proposal_history_and_submission_modules_grant_separate_permissions(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Petugas Riwayat',
                'email' => 'proposal-history@example.test',
                'role' => Role::Operational->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => ['proposals-history'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $historyUser = User::where('email', 'proposal-history@example.test')->firstOrFail();

        $this->assertTrue($historyUser->hasPermission('master-data.proposals.view'));
        $this->assertFalse($historyUser->hasPermission('master-data.proposals.submit'));
        $this->actingAs($historyUser, 'web')
            ->get(route('operasional.master-data-proposals.index'))
            ->assertOk()
            ->assertSee('href="'.route('operasional.master-data-proposals.index').'"', false)
            ->assertDontSee('href="'.route('operasional.master-data-proposals.create').'"', false);
        $this->get(route('operasional.master-data-proposals.create'))->assertForbidden();

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Petugas Pengajuan',
                'email' => 'proposal-submit@example.test',
                'role' => Role::Operational->value,
                'password' => 'Password-aman-123',
                'password_confirmation' => 'Password-aman-123',
                'access_modules' => ['proposals-create'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $submissionUser = User::where('email', 'proposal-submit@example.test')->firstOrFail();

        $this->assertFalse($submissionUser->hasPermission('master-data.proposals.view'));
        $this->assertTrue($submissionUser->hasPermission('master-data.proposals.submit'));
        $this->actingAs($submissionUser, 'web')
            ->get(route('operasional.master-data-proposals.index'))
            ->assertForbidden();
        $this->get(route('operasional.master-data-proposals.create'))
            ->assertOk()
            ->assertSee('Buat pengajuan')
            ->assertDontSee('href="'.route('operasional.master-data-proposals.index').'"', false);
    }
}
