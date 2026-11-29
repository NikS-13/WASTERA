<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireTabAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $guardName = $request->attributes->get('tab_auth_guard');
        abort_unless(is_string($guardName), 403);

        $guard = Auth::guard($guardName);

        if (! $guard->check()) {
            $area = $request->attributes->get('tab_auth_area');
            $loginRoute = $area === 'admin' ? 'admin.login' : 'guest.login';

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest(route($loginRoute));
        }

        Auth::shouldUse($guardName);

        return $next($request);
    }
}
