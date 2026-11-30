<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View
    {
        $webGuard = Auth::guard($this->guardName($request));
        $user = $webGuard->user();
        $legacyWebGuard = Auth::guard('web');

        if ($user?->role === Role::Admin) {
            $webGuard->logout();
            $user = null;
        }

        if ($legacyWebGuard !== $webGuard && $legacyWebGuard->user()?->role === Role::Admin) {
            $legacyWebGuard->logout();
        }

        return view('guest_public.pages.login', [
            'currentUser' => $user,
        ]);
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $webGuard = Auth::guard($this->guardName($request));
        if ($webGuard->user()?->role === Role::Admin) {
            $webGuard->logout();
        }

        $legacyWebGuard = Auth::guard('web');

        if ($legacyWebGuard !== $webGuard && $legacyWebGuard->user()?->role === Role::Admin) {
            $legacyWebGuard->logout();
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        if (! $webGuard->attemptWhen(
            $credentials + ['is_active' => true],
            static fn (User $user): bool => $user->role !== Role::Admin,
            $request->boolean('remember'),
        )) {
            return back()
                ->withErrors(['email' => 'Email atau kata sandi tidak valid.'])
                ->onlyInput('email');
        }
        $intendedUrl = $request->session()->pull('url.intended');
        $request->session()->regenerate();
        $auditTrail->record('auth.login', actor: $webGuard->user());

        $authenticatedUser = $webGuard->user();
        abort_unless($authenticatedUser instanceof User, 403);

        $qrCode = $this->intendedQrScanCode($request, $intendedUrl);

        if ($qrCode !== null) {
            return redirect()->route('qr-scan.index', ['code' => $qrCode]);
        }

        return $this->workspaceDestination($authenticatedUser);
    }

    public function destroy(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $auditTrail->record('auth.logout');
        Auth::guard($this->guardName($request))->logout();
        $request->session()->regenerateToken();

        return redirect()->route('guest.login');
    }

    private function workspaceDestination(User $user): RedirectResponse
    {
        if ($user->hasPermission('dashboard.view')) {
            return redirect()->route('dashboard');
        }

        foreach ([
            'transactions.view' => ['transactions.index'],
            'weighing.access' => ['weighing.index'],
            'weighing.record' => ['weighing.index'],
            'weighing.correction' => ['weighing.index'],
            'approvals.access' => ['supervisor.approvals.index'],
            'reports.view' => ['reports.index'],
            'invoices.reports' => ['reports.invoices.index'],
            'activity.view' => ['activities.index'],
            'master-data.manage' => ['operasional.master-data.index', 'vendors'],
            'profile.view' => ['profile.show'],
        ] as $permission => $route) {
            if ($user->hasPermission($permission)) {
                return redirect()->route(...$route);
            }
        }

        abort(403);
    }

    private function guardName(Request $request): string
    {
        $guardName = $request->attributes->get('tab_auth_guard');

        abort_unless(is_string($guardName), 403);

        return $guardName;
    }

    private function intendedQrScanCode(Request $request, mixed $intendedUrl): ?string
    {
        if (! is_string($intendedUrl)) {
            return null;
        }

        $intendedHost = parse_url($intendedUrl, PHP_URL_HOST);
        $intendedPath = parse_url($intendedUrl, PHP_URL_PATH);

        if (
            ($intendedHost !== null && $intendedHost !== $request->getHost())
            || $intendedPath !== parse_url(route('qr-scan.index'), PHP_URL_PATH)
        ) {
            return null;
        }

        parse_str((string) parse_url($intendedUrl, PHP_URL_QUERY), $query);
        $code = $query['code'] ?? null;

        return is_string($code) && preg_match('/\AWASTERA:1:[a-f0-9]{64}\z/i', $code) === 1
            ? $code
            : null;
    }
}
