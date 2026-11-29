<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_still_view_the_public_homepage(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Setiap perjalanan limbah');
    }

    public function test_login_redirects_non_admin_users_to_the_shared_dashboard(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Password-aman-123',
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'Password-aman-123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_inactive_accounts_cannot_login(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => false,
            'password' => 'Password-aman-123',
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'Password-aman-123',
        ])->assertSessionHasErrors('email');
    }

    public function test_operational_roles_share_the_same_dashboard_and_can_open_their_profile(): void
    {
        foreach ([Role::Operational, Role::Weighing, Role::Supervisor] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $dashboard = $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Dashboard internal')
                ->assertSee('aria-label="Navigasi internal"', false);

            if ($role === Role::Operational) {
                $dashboard
                    ->assertSee('href="'.route('operasional.master-data-proposals.index').'"', false)
                    ->assertSee('href="'.route('operasional.master-data-proposals.create').'"', false)
                    ->assertDontSee('href="'.route('weighing.index').'"', false);
            } elseif ($role === Role::Weighing) {
                $dashboard
                    ->assertSee('href="'.route('weighing.index').'"', false)
                    ->assertDontSee('href="'.route('transactions.index').'"', false)
                    ->assertDontSee('href="'.route('operasional.master-data-proposals.index').'"', false);
            } else {
                $dashboard
                    ->assertSee('href="'.route('transactions.index').'"', false)
                    ->assertSee('href="'.route('supervisor.approvals.index').'"', false)
                    ->assertDontSee('href="'.route('weighing.index').'"', false)
                    ->assertDontSee('href="'.route('operasional.master-data-proposals.index').'"', false);
            }

            $this->get(route('profile.show'))->assertOk()->assertSee($user->email);
            $this->get(route(match ($role) {
                Role::Operational => 'operasional.dashboard',
                Role::Weighing => 'timbang.dashboard',
                Role::Supervisor => 'supervisor.dashboard',
                Role::Admin => 'dashboard',
            }))->assertRedirect(route('dashboard'));
        }
    }

    public function test_operational_users_are_denied_admin_routes(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_the_last_active_super_administrator_cannot_be_deactivated(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.admins.status', $administrator))
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($administrator->fresh()->is_active);
    }
}
