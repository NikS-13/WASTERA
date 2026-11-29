<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::logout();
            $request->session()->regenerateToken();

            $loginRoute = $request->attributes->get('tab_auth_area') === 'admin' ? 'admin.login' : 'guest.login';

            return redirect()->route($loginRoute)->withErrors([
                'email' => 'Akun ini sudah dinonaktifkan. Hubungi administrator sistem.',
            ]);
        }

        return $next($request);
    }
}
