<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\Permission;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\AdminAccessChangeRequest;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RolePermissionController extends Controller
{
    public function index(): View
    {
        /** @var User $account */
        $account = auth()->user();

        return view('admin.roles.index', [
            'roles' => AccessRole::with('permissions')->orderBy('name')->get(),
            'permissionGroups' => AccessPermission::query()
                ->whereNotIn('key', $this->deprecatedPermissionKeys())
                ->orderBy('group')
                ->orderBy('label')
                ->get()
                ->groupBy('group'),
            'availablePermissionKeys' => $this->assignablePermissionKeys($account),
            'canManagePermissions' => $account->hasPermission(Permission::RolesManage),
        ]);
    }

    public function update(
        Request $request,
        AccessRole $role,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $data = $request->validate([
            'permissions' => ['sometimes', 'array', 'max:'.AccessPermission::count()],
            'permissions.*' => ['string', 'distinct', Rule::exists('permissions', 'key')],
        ]);
        $permissionKeys = array_values(array_unique($data['permissions'] ?? []));

        DB::transaction(function () use ($role, $permissionKeys, $auditTrail, $request): void {
            $role = AccessRole::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();
            $actor = $request->user()->fresh();
            $before = $role->permissions()->pluck('permissions.key')->all();

            if ($actor->is_primary_admin) {
                $this->ensureRoleCanReceivePermissions($role, $permissionKeys, $before, $actor);
            } else {
                $this->ensureRequestedPermissionsCanBeReviewed($role, $permissionKeys);
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_role_key' => $role->key,
                    'change_type' => 'role_permissions',
                    'requested_changes' => ['permissions' => $permissionKeys],
                    'status' => 'pending',
                ]);
                $auditTrail->record('role.permissions_change_requested', null, [
                    'role_key' => $role->key,
                    'role_name' => $role->name,
                    'before' => $before,
                    'requested' => $permissionKeys,
                ], actor: $actor);

                return;
            }

            $permissionIds = AccessPermission::query()
                ->whereIn('key', $permissionKeys)
                ->pluck('id')
                ->all();

            $role->permissions()->sync($permissionIds);
            $auditTrail->record('role.permissions_updated', null, [
                'role_key' => $role->key,
                'role_name' => $role->name,
                'before' => $before,
                'after' => $permissionKeys,
            ]);
        });

        return back()->with(
            'status',
            $request->user()->fresh()->is_primary_admin
                ? 'Hak akses role berhasil diperbarui dan langsung berlaku bagi akun yang mengikuti permission role.'
                : 'Perubahan hak akses role dikirim untuk persetujuan Admin Utama pertama.',
        );
    }

    /**
     * @param list<string> $permissionKeys
     * @param list<string> $currentPermissionKeys
     */
    private function ensureRoleCanReceivePermissions(
        AccessRole $role,
        array $permissionKeys,
        array $currentPermissionKeys,
        User $actor,
    ): void {
        $deprecatedPermissions = array_intersect($permissionKeys, $this->deprecatedPermissionKeys());

        if ($deprecatedPermissions !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Permission lama tidak dapat diberikan kembali. Pilih permission aksi yang tersedia.',
            ]);
        }

        if ($role->key !== 'admin' && AccessPermission::query()
            ->whereIn('key', $permissionKeys)
            ->where('is_administrator_only', true)
            ->exists()) {
            throw ValidationException::withMessages([
                'permissions' => 'Permission administrasi sistem hanya dapat diberikan kepada role Administrator.',
            ]);
        }

        if ($role->key !== 'admin') {
            if (! $actor->canDelegatePermissions($permissionKeys)) {
                throw ValidationException::withMessages([
                    'permissions' => 'Administrator hanya dapat memberikan permission yang menjadi kewenangannya.',
                ]);
            }

            return;
        }

        $activeAdministratorExists = \App\Models\User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->exists();
        $requiredPermissions = ['dashboard.view', 'users.view', 'roles.view', 'roles.manage', 'activity.view'];

        if ($activeAdministratorExists && array_diff($requiredPermissions, $permissionKeys) !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Hak akses inti Administrator tidak dapat dicabut selama masih ada akun Administrator aktif.',
            ]);
        }

        $newPermissions = array_diff($permissionKeys, $currentPermissionKeys);

        if ($newPermissions !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Hak akses operasional tidak dapat diberikan kepada role Administrator dari role yang sama. Berikan akses tambahan pada akun Administrator lain melalui pengaturan akun.',
            ]);
        }
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function ensureRequestedPermissionsCanBeReviewed(AccessRole $role, array $permissionKeys): void
    {
        if (array_intersect($permissionKeys, $this->deprecatedPermissionKeys()) !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Permission lama tidak dapat diminta kembali.',
            ]);
        }

        if ($role->key !== 'admin' && AccessPermission::query()
            ->whereIn('key', $permissionKeys)
            ->where('is_administrator_only', true)
            ->exists()) {
            throw ValidationException::withMessages([
                'permissions' => 'Permission khusus Administrator tidak dapat diminta untuk role operasional.',
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function deprecatedPermissionKeys(): array
    {
        return array_map(
            static fn (Permission $permission): string => $permission->value,
            array_filter(Permission::cases(), static fn (Permission $permission): bool => $permission->isDeprecated()),
        );
    }

    /**
     * @return list<string>
     */
    private function assignablePermissionKeys(User $actor): array
    {
        return array_values(array_filter(
            array_map(static fn (Permission $permission): string => $permission->value, Permission::cases()),
            fn (string $permission): bool => ! in_array($permission, $this->deprecatedPermissionKeys(), true)
                && $actor->hasPermission($permission),
        ));
    }
}
