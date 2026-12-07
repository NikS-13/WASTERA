<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\PasswordVerificationCode;
use App\Models\User;
use App\Notifications\PasswordRecoveryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_active_public_user_can_reset_password_with_a_one_time_email_code(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Current-password-123',
        ]);
        $code = $this->requestCode($user, 'password.email');

        $this->from(route('password.request'))
            ->post(route('password.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'New-secure-password-123',
                'password_confirmation' => 'New-secure-password-123',
            ])
            ->assertRedirect(route('guest.login'))
            ->assertSessionHas('status', 'Kata sandi berhasil diperbarui. Silakan Login.');

        $this->assertTrue(Hash::check('New-secure-password-123', $user->fresh()->password));
        $this->assertDatabaseMissing('password_verification_codes', [
            'email' => $user->email,
            'area' => 'public',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.password_reset',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_public_recovery_code_can_be_resent_only_after_sixty_seconds(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('code_sent', true);
        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        Notification::assertSentToTimes($user, PasswordRecoveryCode::class, 1);

        $this->travel(61)->seconds();
        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        Notification::assertSentToTimes($user, PasswordRecoveryCode::class, 2);
    }

    public function test_recovery_email_contains_the_six_digit_code_and_expiry_information(): void
    {
        $notification = new PasswordRecoveryCode('012345');
        $mail = $notification->toMail(new User);

        $this->assertSame(['mail'], $notification->via(new User));
        $this->assertSame('Kode verifikasi reset kata sandi', $mail->subject);
        $this->assertSame('Kode verifikasi Anda: 012345', $mail->introLines[0]);
        $this->assertSame('Kode ini berlaku selama 10 menit dan hanya dapat digunakan satu kali.', $mail->introLines[1]);
    }

    public function test_public_recovery_code_expires_and_locks_after_five_incorrect_attempts(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
            'password' => 'Current-password-123',
        ]);
        $code = $this->requestCode($user, 'password.email');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('password.request'))
                ->post(route('password.verify'), [
                    'email' => $user->email,
                    'code' => '000000' === $code ? '000001' : '000000',
                    'password' => 'New-secure-password-123',
                    'password_confirmation' => 'New-secure-password-123',
                ])
                ->assertRedirect(route('password.request'))
                ->assertSessionHasErrors('code');
        }

        $this->from(route('password.request'))
            ->post(route('password.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'New-secure-password-123',
                'password_confirmation' => 'New-secure-password-123',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame(5, PasswordVerificationCode::query()->where('email', $user->email)->value('attempts'));
        $this->assertTrue(Hash::check('Current-password-123', $user->fresh()->password));

        $expiredUser = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $expiredCode = $this->requestCode($expiredUser, 'password.email');
        $this->travel(11)->minutes();

        $this->from(route('password.request'))
            ->post(route('password.verify'), [
                'email' => $expiredUser->email,
                'code' => $expiredCode,
                'password' => 'New-secure-password-123',
                'password_confirmation' => 'New-secure-password-123',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_admin_recovery_is_separate_from_public_user_recovery(): void
    {
        Notification::fake();
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee(route('admin.password.request'), false);
        $this->get(route('admin.password.request'))->assertOk();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $administrator->email])
            ->assertRedirect(route('password.request'));
        Notification::assertNothingSent();

        $this->from(route('admin.password.request'))
            ->post(route('admin.password.email'), ['email' => $operator->email])
            ->assertRedirect(route('admin.password.request'));
        Notification::assertNothingSent();

        $this->from(route('admin.password.request'))
            ->post(route('admin.password.email'), ['email' => $administrator->email])
            ->assertRedirect(route('admin.password.request'));
        $adminCode = null;
        Notification::assertSentTo(
            $administrator,
            PasswordRecoveryCode::class,
            function (PasswordRecoveryCode $notification) use (&$adminCode): bool {
                $adminCode = $notification->code;

                return true;
            },
        );
        $this->assertIsString($adminCode);
        Notification::assertNotSentTo($operator, PasswordRecoveryCode::class);

        $this->from(route('admin.password.request'))
            ->post(route('admin.password.verify'), [
                'email' => $administrator->email,
                'code' => $adminCode,
                'password' => 'New-admin-password-123',
                'password_confirmation' => 'New-admin-password-123',
            ])
            ->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('New-admin-password-123', $administrator->fresh()->password));
    }

    private function requestCode(User $user, string $route): string
    {
        $isAdmin = $route === 'admin.password.email';
        $requestRoute = $isAdmin ? 'admin.password.request' : 'password.request';

        $this->from(route($requestRoute))
            ->post(route($route), ['email' => $user->email])
            ->assertRedirect(route($requestRoute))
            ->assertSessionHas('code_sent', true);

        $code = null;
        Notification::assertSentTo(
            $user,
            PasswordRecoveryCode::class,
            function (PasswordRecoveryCode $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );

        $this->assertIsString($code);
        $this->assertSame(6, strlen($code));

        return $code;
    }
}
