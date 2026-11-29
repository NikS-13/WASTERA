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

class AdminLoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::guard($this->guardName($request))->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $adminGuard = Auth::guard($this->guardName($request));

        if ($adminGuard->check()) {
            return redirect()->route('admin.dashboard');
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        if (! $adminGuard->attempt($credentials + [
            'role' => Role::Admin->value,
            'is_active' => true,
        ], $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Email atau kata sandi administrator tidak valid.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $auditTrail->record('auth.admin_login', actor: $adminGuard->user());

        return redirect()->route('admin.dashboard');
    }

    public function destroy(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $auditTrail->record('auth.logout');
        Auth::guard($this->guardName($request))->logout();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function guardName(Request $request): string
    {
        $guardName = $request->attributes->get('tab_auth_guard');

        abort_unless(is_string($guardName), 403);

        return $guardName;
    }
}
