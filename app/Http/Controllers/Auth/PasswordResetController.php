<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\PasswordVerificationCode;
use App\Models\User;
use App\Notifications\PasswordRecoveryCode;
use App\Services\AuditTrail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetController extends Controller
{
    private const CODE_EXPIRY_MINUTES = 10;

    private const CODE_MAX_ATTEMPTS = 5;

    private const RESEND_COOLDOWN_SECONDS = 60;

    public function requestForm(Request $request): View
    {
        $isAdmin = $request->attributes->get('tab_auth_area') === 'admin';
        $email = old('email', (string) session('password_recovery_email', ''));

        return view('guest_public.pages.password-email', [
            'isAdmin' => $isAdmin,
            'email' => $email,
            'resendCooldown' => $email === ''
                ? 0
                : RateLimiter::availableIn($this->resendLimiterKey($email, $isAdmin)),
        ]);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        Password::sendResetLink([
            'email' => mb_strtolower(trim($request->string('email')->toString())),
        ]);

        return back()->with(
            'status',
            'Jika email tersebut terdaftar, instruksi reset kata sandi akan dikirim.',
        );
    }

    public function sendVerificationCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = mb_strtolower(trim($validated['email']));
        $isAdmin = $request->attributes->get('tab_auth_area') === 'admin';
        $limiterKey = $this->resendLimiterKey($email, $isAdmin);

        if (! RateLimiter::tooManyAttempts($limiterKey, 1)) {
            RateLimiter::hit($limiterKey, self::RESEND_COOLDOWN_SECONDS);

            $user = User::query()
                ->where('email', $email)
                ->where('is_active', true)
                ->when(
                    $isAdmin,
                    fn (Builder $query): Builder => $query->where('role', Role::Admin->value),
                    fn (Builder $query): Builder => $query->whereIn('role', [
                        Role::Operational->value,
                        Role::Weighing->value,
                        Role::Supervisor->value,
                    ]),
                )
                ->first();

            if ($user !== null) {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $codeHash = Hash::make($code);

                $verification = PasswordVerificationCode::query()->updateOrCreate(
                    ['email' => $email, 'area' => $isAdmin ? 'admin' : 'public'],
                    [
                        'code_hash' => $codeHash,
                        'expires_at' => now()->addMinutes(self::CODE_EXPIRY_MINUTES),
                        'attempts' => 0,
                    ],
                );

                try {
                    $user->notify(new PasswordRecoveryCode($code));
                } catch (TransportExceptionInterface $exception) {
                    PasswordVerificationCode::query()
                        ->whereKey($verification->getKey())
                        ->where('code_hash', $codeHash)
                        ->delete();

                    Log::warning('Password recovery code email delivery failed.', [
                        'mailer' => config('mail.default'),
                        'exception_class' => $exception::class,
                    ]);
                }
            }
        }

        return back()
            ->withInput(['email' => $email])
            ->with('password_recovery_email', $email)
            ->with('code_sent', true)
            ->with('status', 'Jika email tersebut terdaftar dan aktif, kode dapat digunakan selama 10 menit setelah diterima. Periksa folder Spam atau coba kembali setelah 60 detik jika kode belum masuk.');
    }

    public function verifyCode(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', 'max:255', PasswordRule::min(12)],
        ]);
        $email = mb_strtolower(trim($credentials['email']));
        $isAdmin = $request->attributes->get('tab_auth_area') === 'admin';
        $area = $isAdmin ? 'admin' : 'public';
        $user = User::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->when(
                $isAdmin,
                fn (Builder $query): Builder => $query->where('role', Role::Admin->value),
                fn (Builder $query): Builder => $query->whereIn('role', [
                    Role::Operational->value,
                    Role::Weighing->value,
                    Role::Supervisor->value,
                ]),
            )
            ->first();

        $wasReset = DB::transaction(function () use ($auditTrail, $area, $credentials, $email, $user): bool {
            $verification = PasswordVerificationCode::query()
                ->where('email', $email)
                ->where('area', $area)
                ->lockForUpdate()
                ->first();

            if (
                $user === null
                || $verification === null
                || $verification->expires_at->isPast()
                || $verification->attempts >= self::CODE_MAX_ATTEMPTS
            ) {
                return false;
            }

            if (! Hash::check($credentials['code'], $verification->code_hash)) {
                $verification->increment('attempts');

                return false;
            }

            $user->forceFill([
                'password' => Hash::make($credentials['password']),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('password_reset_tokens')->where('email', $email)->delete();
            $verification->delete();

            event(new PasswordReset($user));
            $auditTrail->record('auth.password_reset', $user, actor: $user);

            return true;
        });

        if ($wasReset) {
            $request->session()->forget('password_recovery_email');

            return redirect()
                ->route($isAdmin ? 'admin.login' : 'guest.login')
                ->with('status', 'Kata sandi berhasil diperbarui. Silakan Login.');
        }

        return back()
            ->withErrors(['code' => 'Kode tidak valid, kedaluwarsa, atau batas percobaan telah tercapai. Minta kode baru untuk mencoba kembali.'])
            ->withInput(['email' => $email])
            ->with('password_recovery_email', $email)
            ->with('code_sent', true);
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('guest_public.pages.password-reset', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', 'max:255', PasswordRule::min(12)],
        ]);

        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        $status = Password::reset(
            $credentials,
            function (User $user, string $password) use ($auditTrail): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
                $auditTrail->record('auth.password_reset', $user);
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('guest.login')->with('status', 'Kata sandi berhasil diperbarui. Silakan Login.');
        }

        return back()->withErrors(['email' => __($status)])->withInput($request->only('email'));
    }

    private function resendLimiterKey(string $email, bool $isAdmin): string
    {
        return 'password-recovery:'.($isAdmin ? 'admin' : 'public').':'.hash('sha256', $email);
    }
}
