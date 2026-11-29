<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthenticationController extends Controller
{
    public function store(Request $request, AuditTrail $auditTrail): JsonResponse
    {
        $deviceName = $request->input('device_name');

        if (is_string($deviceName)) {
            $request->merge(['device_name' => trim($deviceName)]);
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'area' => ['required', Rule::in(['workspace', 'admin'])],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $email = mb_strtolower(trim($credentials['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(
                ['message' => 'Email atau kata sandi tidak valid.'],
                Response::HTTP_UNAUTHORIZED,
            );
        }

        if (! $user->is_active) {
            return response()->json(
                ['message' => 'Akun tidak aktif.'],
                Response::HTTP_FORBIDDEN,
            );
        }

        $isAdministrator = $user->role === Role::Admin;

        if (($credentials['area'] === 'admin') !== $isAdministrator) {
            return response()->json(
                ['message' => 'Akun tidak berwenang masuk melalui area ini.'],
                Response::HTTP_FORBIDDEN,
            );
        }

        $expiresAt = now()->addHours(12);
        $token = $user->createToken(
            'Android: '.$credentials['device_name'],
            ['*'],
            $expiresAt,
        );

        $auditTrail->record('auth.api_login', actor: $user);

        return response()->json([
            'data' => [
                'access_token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toISOString(),
                'user' => $this->userData($user),
            ],
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->clearPermissionCache();

        return response()->json([
            'data' => $this->userData($user),
        ]);
    }

    public function destroy(Request $request, AuditTrail $auditTrail): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(
                ['message' => 'Unauthenticated.'],
                Response::HTTP_UNAUTHORIZED,
            );
        }

        $auditTrail->record('auth.api_logout', actor: $user);
        $token->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    /**
     * @return array{id: int|string, name: string, email: string, role: string, permissions: list<string>}
     */
    private function userData(User $user): array
    {
        $permissions = $user->is_super_admin
            ? array_map(
                static fn (Permission $permission): string => $permission->value,
                Permission::cases(),
            )
            : $user->effectivePermissionKeys();

        sort($permissions);

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'permissions' => $permissions,
        ];
    }
}
