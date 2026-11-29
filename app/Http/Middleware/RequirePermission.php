<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->is_active, 403);

        $user->clearPermissionCache();

        $requiresAnyPermission = ($permissions[0] ?? null) === 'any';
        $requiredPermissions = $requiresAnyPermission ? array_slice($permissions, 1) : $permissions;

        abort_unless($requiredPermissions !== [], 403);

        $hasAnyPermission = false;

        foreach ($requiredPermissions as $permission) {
            if ($user->hasPermission($permission)) {
                $hasAnyPermission = true;
            } elseif (! $requiresAnyPermission) {
                abort(403);
            }
        }

        abort_unless(! $requiresAnyPermission || $hasAnyPermission, 403);

        return $next($request);
    }
}
