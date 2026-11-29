<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\AdminAccessChangeRequest;
use App\Models\User;
use App\Support\AdminPermissionModules;
use Illuminate\Validation\ValidationException;

class AdminAccessChangeApplier
{
    public function apply(AdminAccessChangeRequest $accessChangeRequest): void
    {
        match ($accessChangeRequest->change_type) {
            'admin_access' => $this->applyAdminAccess($accessChangeRequest),
            'user_access' => $this->applyUserAccess($accessChangeRequest),
            'role_permissions' => $this->applyRolePermissions($accessChangeRequest),
            default => throw ValidationException::withMessages([
                'access_request' => 'Jenis permintaan hak akses tidak dikenal.',
            ]),
        };
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function applyAdminAccess(AdminAccessChangeRequest $accessChangeRequest): void
    {
        $target = $this->lockedTargetUser($accessChangeRequest);
        $changes = $accessChangeRequest->requested_changes;
        $modules = $this->validatedModules($changes['modules'] ?? null);
        $isSuperAdmin = (bool) ($changes['is_super_admin'] ?? false);

        if ($isSuperAdmin && array_diff(AdminPermissionModules::moduleKeys(), $modules) !== []) {
            throw ValidationException::withMessages([
                'access_request' => 'Admin utama harus memiliki seluruh hak akses modul.',
            ]);
        }

        $target->fill([
            'is_active' => (bool) ($changes['is_active'] ?? false),
            'is_super_admin' => $isSuperAdmin,
        ])->save();
        $this->syncPermissionOverrides(
            $target,
            AdminPermissionModules::permissionKeysFor($modules),
        );
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function applyUserAccess(AdminAccessChangeRequest $accessChangeRequest): void
    {
        $target = $this->lockedTargetUser($accessChangeRequest);
        $changes = $accessChangeRequest->requested_changes;
        $role = Role::tryFrom((string) ($changes['role'] ?? ''));
        $permissionMode = $changes['permission_mode'] ?? null;
        $permissionKeys = $this->validatedPermissionKeys($changes['permissions'] ?? null, false);

        if ($role === null || $role === Role::Admin || ! in_array($permissionMode, ['role', 'custom'], true)) {
            throw ValidationException::withMessages([
                'access_request' => 'Data akses pengguna yang diminta tidak valid.',
            ]);
        }

        $target->fill([
            'role' => $role,
            'is_active' => (bool) ($changes['is_active'] ?? false),
        ])->save();

        $this->syncPermissionOverrides(
            $target,
            $permissionMode === 'custom' ? $permissionKeys : [],
            $permissionMode === 'custom',
        );
    }

    private function applyRolePermissions(AdminAccessChangeRequest $accessChangeRequest): void
    {
        $role = AccessRole::query()
            ->whereKey($accessChangeRequest->target_role_key)
            ->lockForUpdate()
            ->firstOrFail();
        $permissionKeys = $this->validatedPermissionKeys(
            $accessChangeRequest->requested_changes['permissions'] ?? null,
            $role->key === Role::Admin->value,
        );
        $currentPermissionKeys = $role->permissions()->pluck('permissions.key')->all();
        $newPermissions = array_diff($permissionKeys, $currentPermissionKeys);

        if ($role->key === Role::Admin->value) {
            $activeAdministratorExists = User::query()
                ->where('role', Role::Admin->value)
                ->where('is_active', true)
                ->exists();
            $requiredPermissions = ['dashboard.view', 'users.view', 'roles.view', 'roles.manage', 'activity.view'];

            if ($activeAdministratorExists && array_diff($requiredPermissions, $permissionKeys) !== []) {
                throw ValidationException::withMessages([
                    'access_request' => 'Hak akses inti Administrator tidak dapat dicabut.',
                ]);
            }

            if ($newPermissions !== []) {
                throw ValidationException::withMessages([
                    'access_request' => 'Hak akses role Administrator tidak dapat ditambah melalui role.',
                ]);
            }
        } elseif (AccessPermission::query()
            ->whereIn('key', $permissionKeys)
            ->where('is_administrator_only', true)
            ->exists()) {
            throw ValidationException::withMessages([
                'access_request' => 'Permission khusus Administrator tidak dapat diberikan kepada role operasional.',
            ]);
        }

        $permissionIds = AccessPermission::query()
            ->whereIn('key', $permissionKeys)
            ->pluck('id')
            ->all();
        $role->permissions()->sync($permissionIds);
    }

    private function lockedTargetUser(AdminAccessChangeRequest $accessChangeRequest): User
    {
        $target = User::query()
            ->whereKey($accessChangeRequest->target_user_id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($target->is_primary_admin) {
            throw ValidationException::withMessages([
                'access_request' => 'Hak akses Admin Utama pertama tidak dapat diubah.',
            ]);
        }

        if ($accessChangeRequest->change_type === 'admin_access' && $target->role !== Role::Admin) {
            throw ValidationException::withMessages([
                'access_request' => 'Permintaan ini bukan untuk akun Administrator.',
            ]);
        }

        if ($accessChangeRequest->change_type === 'user_access' && $target->role === Role::Admin) {
            throw ValidationException::withMessages([
                'access_request' => 'Permintaan ini bukan untuk akun pengguna operasional.',
            ]);
        }

        return $target;
    }

    /**
     * @return list<string>
     */
    private function validatedModules(mixed $modules): array
    {
        if (! is_array($modules) || array_diff($modules, AdminPermissionModules::moduleKeys()) !== []) {
            throw ValidationException::withMessages([
                'access_request' => 'Daftar modul yang diminta tidak valid.',
            ]);
        }

        return array_values(array_unique($modules));
    }

    /**
     * @return list<string>
     */
    private function validatedPermissionKeys(mixed $permissionKeys, bool $includeAdministratorPermissions): array
    {
        if (! is_array($permissionKeys) || array_filter($permissionKeys, 'is_string') !== $permissionKeys) {
            throw ValidationException::withMessages([
                'access_request' => 'Daftar hak akses yang diminta tidak valid.',
            ]);
        }

        $keys = array_values(array_unique($permissionKeys));
        $permissions = AccessPermission::query()
            ->whereIn('key', $keys)
            ->get(['key', 'is_administrator_only'])
            ->keyBy('key');

        if ($permissions->count() !== count($keys)) {
            throw ValidationException::withMessages([
                'access_request' => 'Daftar hak akses berisi permission yang tidak dikenal.',
            ]);
        }

        foreach ($keys as $key) {
            $permission = Permission::tryFrom($key);

            if ($permission === null
                || $permission->isDeprecated()
                || $permission->isAccountSpecific()
                || (! $includeAdministratorPermissions && $permissions[$key]->is_administrator_only)) {
                throw ValidationException::withMessages([
                    'access_request' => 'Permission lama atau khusus Administrator tidak dapat diberikan dalam permintaan ini.',
                ]);
            }
        }

        return $keys;
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function syncPermissionOverrides(
        User $user,
        array $permissionKeys,
        bool $isCustom = true,
    ): void {
        if (! $isCustom) {
            $user->permissionOverrides()->detach();
            $user->clearPermissionCache();

            return;
        }

        $selected = array_fill_keys($permissionKeys, true);
        $overrides = [];

        foreach (AccessPermission::query()->get(['id', 'key', 'is_administrator_only']) as $permission) {
            if ($user->role !== Role::Admin
                && ($permission->is_administrator_only
                    || in_array($permission->key, array_map(
                        static fn (Permission $item): string => $item->value,
                        array_filter(Permission::cases(), static fn (Permission $item): bool => $item->isDeprecated()),
                    ), true))) {
                continue;
            }

            $overrides[$permission->id] = [
                'is_granted' => isset($selected[$permission->key]),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $user->permissionOverrides()->sync($overrides);
        $user->clearPermissionCache();
    }
}
