<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\AdminAccessChangeRequest;
use App\Models\User;
use App\Services\AuditTrail;
use App\Support\UserAccessModules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $roles = $this->operationalRoles();
        $roleValues = array_keys($roles);
        $editUserId = $request->query('edit', old('user_form_user_id'));
        $editingUser = null;

        if ($editUserId !== null && $editUserId !== '') {
            abort_unless(is_scalar($editUserId), 404);
            $editingUser = User::query()
                ->whereIn('role', $roleValues)
                ->findOrFail($editUserId);
            $this->ensureOperationalUser($editingUser);
        }

        $users = User::query()
            ->whereIn('role', $roleValues)
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.trim($request->string('q')->toString()).'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)->orWhere('email', 'like', $term);
                });
            })
            ->when(in_array($request->query('role'), $roleValues, true), fn ($query, string $role) => $query->where('role', $role))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->query('status') === 'active');
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $roleAccessDefaults = [];

        foreach ($roles as $roleValue => $label) {
            $role = Role::from($roleValue);
            $roleAccessDefaults[$roleValue] = UserAccessModules::moduleKeysForPermissions(
                $role,
                $this->rolePermissionKeys($role),
            );
        }

        $createUser = new User(['is_active' => true, 'role' => Role::Operational]);
        $createSelectedModules = $this->modulesFromOldInput(
            'create',
            Role::Operational,
            $roleAccessDefaults[Role::Operational->value] ?? [],
        );
        $editSelectedModules = $editingUser === null
            ? []
            : $this->modulesFromOldInput(
                'edit',
                $editingUser->role,
                UserAccessModules::moduleKeysForPermissions($editingUser->role, $editingUser->effectivePermissionKeys()),
            );

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'createUser' => $createUser,
            'editingUser' => $editingUser,
            'permissionGroupsByRole' => UserAccessModules::allGroups(),
            'roleAccessDefaults' => $roleAccessDefaults,
            'createSelectedModules' => $createSelectedModules,
            'editSelectedModules' => $editSelectedModules,
            'showCreateModal' => $request->query('create') === '1' || old('user_form_context') === 'create',
            'showEditModal' => $editingUser !== null
                && ($request->query('edit') !== null || old('user_form_context') === 'edit'),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('admin.users.index', ['create' => '1']);
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys($this->operationalRoles()))],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
            'access_modules' => ['sometimes', 'array', 'max:'.count(UserAccessModules::allModuleKeys())],
            'access_modules.*' => ['string', 'distinct', Rule::in(UserAccessModules::allModuleKeys())],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        $data['role'] = Role::from($data['role']);
        $data['is_active'] = true;
        $moduleKeys = array_values(array_unique($data['access_modules'] ?? []));
        $this->ensureModulesBelongToRole($moduleKeys, $data['role']);
        $permissionKeys = UserAccessModules::permissionKeysForModules($data['role'], $moduleKeys);
        $permissionMode = $this->permissionModeFor($data['role'], $permissionKeys);
        $actor = $request->user()->fresh();
        if ($actor->is_primary_admin) {
            if ($permissionMode === 'custom') {
                $this->ensurePermissionsCanBeAssigned($permissionKeys, $data['role'], $actor);
            } else {
                $this->ensureRoleCanBeAssigned($data['role'], $actor);
            }
        }
        $requiresApproval = ! $actor->is_primary_admin;
        $data['is_active'] = ! $requiresApproval;
        unset($data['access_modules']);
        $data['permissions'] = null;

        DB::transaction(function () use ($data, $permissionKeys, $permissionMode, $requiresApproval, $actor, $auditTrail): void {
            $user = User::create($data);
            $this->syncPermissionOverrides(
                $user,
                $requiresApproval || $permissionMode === 'custom',
                $requiresApproval ? [] : $permissionKeys,
            );

            if ($requiresApproval) {
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $user->getKey(),
                    'change_type' => 'user_access',
                    'requested_changes' => [
                        'role' => $data['role']->value,
                        'is_active' => true,
                        'permission_mode' => $permissionMode,
                        'permissions' => $permissionKeys,
                    ],
                    'status' => 'pending',
                ]);
                $auditTrail->record('user.access_change_requested', $user, [
                    'role' => $data['role']->value,
                    'permissions' => $permissionKeys,
                    'new_account' => true,
                ], actor: $actor);
            } else {
                $auditTrail->record('user.created', $user, [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'is_active' => $user->is_active,
                    'permissions' => $user->effectivePermissionKeys(),
                ], actor: $actor);
            }
        });

        return redirect()->route('admin.users.index')->with(
            'status',
            $requiresApproval
                ? 'Akun pengguna dibuat nonaktif. Permintaan akses menunggu persetujuan Admin Utama pertama.'
                : 'Akun pengguna berhasil dibuat.',
        );
    }

    public function edit(User $user): RedirectResponse
    {
        $this->ensureOperationalUser($user);

        return redirect()->route('admin.users.index', ['edit' => $user->getKey()]);
    }

    public function update(Request $request, User $user, AuditTrail $auditTrail): RedirectResponse
    {
        $this->ensureOperationalUser($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys($this->operationalRoles()))],
            'password' => ['nullable', 'string', 'min:12', 'max:255', 'confirmed'],
            'access_modules' => ['sometimes', 'array', 'max:'.count(UserAccessModules::allModuleKeys())],
            'access_modules.*' => ['string', 'distinct', Rule::in(UserAccessModules::allModuleKeys())],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        $data['role'] = Role::from($data['role']);
        $moduleKeys = array_values(array_unique($data['access_modules'] ?? []));
        $this->ensureModulesBelongToRole($moduleKeys, $data['role']);
        $permissionKeys = UserAccessModules::permissionKeysForModules($data['role'], $moduleKeys);
        $permissionMode = $this->permissionModeFor($data['role'], $permissionKeys);
        unset($data['access_modules']);
        $data['permissions'] = null;

        if (blank($data['password'])) {
            unset($data['password']);
        }

        $actor = $request->user()->fresh();
        $accessChangeRequested = DB::transaction(function () use (
            $data,
            $user,
            $permissionKeys,
            $permissionMode,
            $actor,
            $request,
            $auditTrail,
        ): bool {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureAdminAccessIsPreserved($user, $data['role'], $user->is_active);
            $beforePermissions = $user->effectivePermissionKeys();

            if ($actor->is_primary_admin) {
                if ($permissionMode === 'custom') {
                    $this->ensurePermissionsCanBeAssigned($permissionKeys, $data['role'], $actor);
                } else {
                    $this->ensureRoleCanBeAssigned($data['role'], $actor);
                }
            }

            if ($user->is($request->user())) {
                $adminOnlyPermissions = AccessPermission::query()
                    ->where('is_administrator_only', true)
                    ->pluck('key')
                    ->all();
                $currentPermissions = array_values(array_diff($beforePermissions, $adminOnlyPermissions));
                $requestedPermissions = array_values(array_diff($permissionKeys, $adminOnlyPermissions));
                sort($currentPermissions);
                sort($requestedPermissions);

                if ($permissionMode !== ($user->permissionOverrides()->exists() ? 'custom' : 'role')
                    || ($permissionMode === 'custom' && $currentPermissions !== $requestedPermissions)) {
                    throw ValidationException::withMessages([
                        'access_modules' => 'Hak akses akun administrator yang sedang digunakan tidak dapat diubah dari akunnya sendiri.',
                    ]);
                }
            }

            $before = [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
                'permissions' => $beforePermissions,
            ];
            $currentPermissionMode = $user->permissionOverrides()->exists() ? 'custom' : 'role';
            $currentCustomPermissions = $user->permissionOverrides()
                ->wherePivot('is_granted', true)
                ->pluck('permissions.key')
                ->all();
            $permissionsChanged = $permissionMode !== $currentPermissionMode;

            if ($permissionMode === 'custom' && $currentPermissionMode === 'custom') {
                sort($currentCustomPermissions);
                $requestedCustomPermissions = $permissionKeys;
                sort($requestedCustomPermissions);
                $permissionsChanged = $currentCustomPermissions !== $requestedCustomPermissions;
            }

            $accessChanged = $user->role !== $data['role'] || $permissionsChanged;
            $requiresApproval = $accessChanged && ! $actor->is_primary_admin;
            $updates = $data;

            if ($requiresApproval) {
                unset($updates['role']);
            }

            $user->update($updates);

            if ($requiresApproval) {
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $user->getKey(),
                    'change_type' => 'user_access',
                    'requested_changes' => [
                        'role' => $data['role']->value,
                        'is_active' => $user->is_active,
                        'permission_mode' => $permissionMode,
                        'permissions' => $permissionKeys,
                    ],
                    'status' => 'pending',
                ]);
            } else {
                $this->syncPermissionOverrides(
                    $user,
                    $permissionMode === 'custom',
                    $permissionKeys,
                );
            }

            $auditTrail->record('user.updated', $user, [
                'before' => $before,
                'after' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'is_active' => $user->is_active,
                    'permissions' => $user->effectivePermissionKeys(),
                ],
                'access_change_requested' => $requiresApproval,
                'requested_permissions' => $requiresApproval ? $permissionKeys : null,
            ], actor: $actor);

            return $requiresApproval;
        });

        return redirect()->route('admin.users.index')->with(
            'status',
            $accessChangeRequested
                ? 'Data pengguna diperbarui. Perubahan akses menunggu persetujuan Admin Utama pertama.'
                : 'Data pengguna berhasil diperbarui.',
        );
    }

    public function toggleStatus(Request $request, User $user, AuditTrail $auditTrail): RedirectResponse
    {
        $this->ensureOperationalUser($user);
        $actor = $request->user()->fresh();

        $requiresApproval = DB::transaction(function () use ($user, $auditTrail, $actor): bool {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $nextStatus = ! $user->is_active;
            $this->ensureAdminAccessIsPreserved($user, $user->role, $nextStatus);

            if (! $actor->is_primary_admin) {
                $permissionMode = $user->permissionOverrides()->exists() ? 'custom' : 'role';
                $permissions = $permissionMode === 'custom'
                    ? $user->permissionOverrides()->wherePivot('is_granted', true)->pluck('permissions.key')->all()
                    : [];
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $user->getKey(),
                    'change_type' => 'user_access',
                    'requested_changes' => [
                        'role' => $user->role->value,
                        'is_active' => $nextStatus,
                        'permission_mode' => $permissionMode,
                        'permissions' => $permissions,
                    ],
                    'status' => 'pending',
                ]);
                $auditTrail->record('user.access_change_requested', $user, [
                    'is_active' => $nextStatus,
                ], actor: $actor);

                return true;
            }

            $user->update(['is_active' => $nextStatus]);
            $auditTrail->record('user.status_changed', $user, [
                'is_active' => $nextStatus,
            ], actor: $actor);

            return false;
        });

        return back()->with(
            'status',
            $requiresApproval
                ? 'Permintaan perubahan status menunggu persetujuan Admin Utama pertama.'
                : 'Status akun berhasil diperbarui.',
        );
    }

    public function sendPasswordResetLink(User $user, AuditTrail $auditTrail): RedirectResponse
    {
        $this->ensureOperationalUser($user);

        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors(['email' => __($status)]);
        }

        $auditTrail->record('user.password_reset_link_sent', $user);

        return back()->with('status', 'Tautan reset kata sandi telah dikirim ke alamat email pengguna.');
    }

    private function ensureAdminAccessIsPreserved(User $user, Role $newRole, bool $isActive): void
    {
        if ($user->is(auth()->user()) && (! $isActive || $newRole !== Role::Admin)) {
            throw ValidationException::withMessages([
                'role' => 'Akun administrator yang sedang digunakan tidak dapat dinonaktifkan atau diubah perannya.',
            ]);
        }

        $removesActiveAdmin = $user->role === Role::Admin && (! $isActive || $newRole !== Role::Admin);

        $activeAdminIds = User::where('role', Role::Admin->value)
            ->where('is_active', true)
            ->lockForUpdate()
            ->pluck('id');

        if ($removesActiveAdmin && $activeAdminIds->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'Administrator aktif terakhir tidak dapat dinonaktifkan atau diubah perannya.',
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
     * @return array<string, string>
     */
    private function operationalRoles(): array
    {
        return array_filter(
            Role::options(),
            fn (string $label, string $value): bool => $value !== Role::Admin->value,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function ensureOperationalUser(User $user): void
    {
        abort_if($user->role === Role::Admin, 404);
    }

    /**
     * @param list<string> $moduleKeys
     */
    private function ensureModulesBelongToRole(array $moduleKeys, Role $role): void
    {
        if (array_diff($moduleKeys, UserAccessModules::moduleKeysForRole($role)) !== []) {
            throw ValidationException::withMessages([
                'access_modules' => 'Pilih hak akses yang tersedia untuk peran tersebut.',
            ]);
        }
    }

    /**
     * @param list<string> $permissionKeys
     * @return list<string>
     */
    private function rolePermissionKeys(Role $role): array
    {
        return AccessRole::query()
            ->whereKey($role->value)
            ->firstOrFail()
            ->permissions()
            ->where('permissions.is_administrator_only', false)
            ->whereNotIn('permissions.key', $this->deprecatedPermissionKeys())
            ->pluck('permissions.key')
            ->all();
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function permissionModeFor(Role $role, array $permissionKeys): string
    {
        $rolePermissionKeys = $this->rolePermissionKeys($role);
        sort($permissionKeys);
        sort($rolePermissionKeys);

        return $permissionKeys === $rolePermissionKeys ? 'role' : 'custom';
    }

    /**
     * @param list<string> $defaultModules
     * @return list<string>
     */
    private function modulesFromOldInput(string $context, Role $role, array $defaultModules): array
    {
        if (old('user_form_context') !== $context) {
            return $defaultModules;
        }

        $oldRole = Role::tryFrom((string) old('role', $role->value));
        $oldModules = old('access_modules', []);

        if ($oldRole === null || ! is_array($oldModules)) {
            return [];
        }

        return array_values(array_intersect($oldModules, UserAccessModules::moduleKeysForRole($oldRole)));
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function ensurePermissionsCanBeAssigned(
        array $permissionKeys,
        Role $role,
        User $actor,
    ): void {
        if (array_intersect($permissionKeys, $this->deprecatedPermissionKeys()) !== []) {
            throw ValidationException::withMessages([
                'access_modules' => 'Permission lama tidak dapat diberikan kembali. Pilih hak akses menu yang tersedia.',
            ]);
        }

        if ($role !== Role::Admin && $permissionKeys !== []) {
            $containsAdministratorPermission = AccessPermission::query()
                ->whereIn('key', $permissionKeys)
                ->where('is_administrator_only', true)
                ->exists();

            if ($containsAdministratorPermission) {
                throw ValidationException::withMessages([
                    'access_modules' => 'Permission administrasi sistem hanya dapat diberikan kepada Administrator.',
                ]);
            }
        }

        if (! $actor->canDelegatePermissions($permissionKeys)) {
            throw ValidationException::withMessages([
                'access_modules' => 'Administrator hanya dapat memberikan hak akses yang menjadi kewenangannya.',
            ]);
        }
    }

    private function ensureRoleCanBeAssigned(Role $role, User $actor): void
    {
        $rolePermissions = AccessPermission::query()
            ->whereHas('roles', fn ($query) => $query->where('roles.key', $role->value))
            ->whereNotIn('key', $this->deprecatedPermissionKeys())
            ->pluck('key')
            ->all();

        if (! $actor->canDelegatePermissions($rolePermissions)) {
            throw ValidationException::withMessages([
                'role' => 'Role tersebut mencakup permission di luar kewenangan Administrator.',
            ]);
        }
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function syncPermissionOverrides(User $user, bool $isCustom, array $permissionKeys): void
    {
        if (! $isCustom) {
            $user->permissionOverrides()->detach();
            $user->clearPermissionCache();

            return;
        }

        $selected = array_fill_keys($permissionKeys, true);
        $overrides = [];

        foreach (AccessPermission::query()->get(['id', 'key', 'is_administrator_only']) as $permission) {
            if ($permission->is_administrator_only || in_array($permission->key, $this->deprecatedPermissionKeys(), true)) {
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
