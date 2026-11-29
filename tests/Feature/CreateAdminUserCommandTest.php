<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_the_first_administrator_account(): void
    {
        $this->artisan('create:admin')
            ->expectsQuestion('Administrator name', 'Initial Administrator')
            ->expectsQuestion('Administrator email', 'admin@example.test')
            ->expectsQuestion('Password (minimum 12 characters)', 'Strong-Password-123')
            ->expectsQuestion('Confirm password', 'Strong-Password-123')
            ->expectsOutputToContain('Administrator account created.')
            ->assertExitCode(0);

        $administrator = User::where('email', 'admin@example.test')->firstOrFail();

        $this->assertSame(Role::Admin, $administrator->role);
        $this->assertTrue($administrator->is_active);
        $this->assertTrue($administrator->is_super_admin);
        $this->assertTrue($administrator->is_primary_admin);
        $this->assertTrue(Hash::check('Strong-Password-123', $administrator->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.admin_bootstrapped',
            'subject_id' => $administrator->id,
        ]);
    }

    public function test_command_resets_the_existing_administrator_and_retains_audit_logs(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'is_primary_admin' => true,
            'name' => 'Old Administrator',
            'email' => 'old-admin@example.test',
            'password' => 'Old-Password-123',
        ]);

        AuditLog::create([
            'user_id' => null,
            'event' => 'user.admin_bootstrapped',
            'subject_type' => User::class,
            'subject_id' => $administrator->id,
        ]);

        $this->artisan('create:admin')
            ->expectsConfirmation(
                'An administrator already exists. Reset its name, email, and password? Existing audit logs will be retained.',
                'yes',
            )
            ->expectsQuestion('Administrator name', 'New Administrator')
            ->expectsQuestion('Administrator email', 'new-admin@example.test')
            ->expectsQuestion('Password (minimum 12 characters)', 'New-Strong-Password-123')
            ->expectsQuestion('Confirm password', 'New-Strong-Password-123')
            ->expectsOutputToContain('Administrator credentials reset.')
            ->assertExitCode(0);

        $administrator->refresh();

        $this->assertSame('New Administrator', $administrator->name);
        $this->assertSame('new-admin@example.test', $administrator->email);
        $this->assertSame(Role::Admin, $administrator->role);
        $this->assertTrue($administrator->is_active);
        $this->assertTrue($administrator->is_super_admin);
        $this->assertTrue($administrator->is_primary_admin);
        $this->assertTrue(Hash::check('New-Strong-Password-123', $administrator->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.admin_bootstrapped',
            'subject_id' => $administrator->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.admin_access_reset',
            'subject_id' => $administrator->id,
        ]);
    }

    public function test_command_does_not_change_the_administrator_when_reset_is_declined(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'name' => 'Existing Administrator',
            'email' => 'existing-admin@example.test',
        ]);

        $this->artisan('create:admin')
            ->expectsConfirmation(
                'An administrator already exists. Reset its name, email, and password? Existing audit logs will be retained.',
                'no',
            )
            ->expectsOutputToContain('Administrator account was not changed.')
            ->assertExitCode(1);

        $this->assertSame('Existing Administrator', $administrator->fresh()->name);
        $this->assertSame('existing-admin@example.test', $administrator->fresh()->email);
    }
}
