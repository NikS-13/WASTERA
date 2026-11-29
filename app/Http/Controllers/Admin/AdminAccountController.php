<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AccessPermission;
use App\Models\AdminAccessChangeRequest;
use App\Models\User;
use App\Services\AuditTrail;
use App\Support\AdminPermissionModules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminAccountController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user()->fresh();
        $editAdminId = $request->query('edit', old('admin_form_admin_id'));
        $editingAdmin = null;

        if ($editAdminId !== null && $editAdminId !== '') {
            abort_unless(is_scalar($editAdminId), 404);
            $editingAdmin = User::query()
                ->where('role', Role::Admin->value)
                ->findOrFail($editAdminId);
            $this->ensureManageableAdmin($editingAdmin, $actor);
        }

        $admins = User::query()
            ->where('role', Role::Admin->value)
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.trim($request->string('q')->toString()).'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)->orWhere('email', 'like', $term);
                });
            })
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->query('status') === 'active');
            })
            ->orderByDesc('is_super_admin')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $accessChangeRequests = AdminAccessChangeRequest::query()
            ->with(['requester', 'targetUser', 'targetRole'])
            ->where('status', 'pending')
            ->when(
                ! $actor->is_primary_admin,
                fn ($query) => $query->where('requested_by', $actor->getKey()),
            )
            ->latest()
            ->limit(20)
            ->get();

        return view('admin.admins.index', [
            'admins' => $admins,
            'accessChangeRequests' => $accessChangeRequests,
            'permissionModules' => AdminPermissionModules::groups(),
            'permissionLabels' => AccessPermission::query()->pluck('label', 'key'),
            'createAdmin' => new User([
                'role' => Role::Admin,
                'is_active' => true,
                'is_super_admin' => false,
            ]),
            'selectedModules' => old('modules', []),
            'availableModules' => $this->availableModules($actor),
            'isPrimaryTarget' => false,
            'isFirstAdmin' => ! User::query()->where('role', Role::Admin->value)->exists(),
            'canChangePrimaryStatus' => true,
            'showCreateModal' => $request->query('create') === '1' || old('admin_form_context') === 'create',
            'editingAdmin' => $editingAdmin,
            'editSelectedModules' => $editingAdmin?->is_super_admin
                ? AdminPermissionModules::moduleKeys()
                : AdminPermissionModules::modulesForPermissionKeys($editingAdmin?->effectivePermissionKeys() ?? []),
            'showEditModal' => $editingAdmin !== null
                && ($request->query('edit') !== null || old('admin_form_context') === 'edit'),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('admin.admins.index', ['create' => '1']);
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $moduleKeys = AdminPermissionModules::moduleKeys();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
            'is_super_admin' => ['sometimes', 'boolean'],
            'modules' => ['sometimes', 'array', 'max:'.count($moduleKeys)],
            'modules.*' => ['string', 'distinct', Rule::in($moduleKeys)],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        $requestedModules = array_values(array_unique($data['modules'] ?? []));
        $actor = $request->user()->fresh();

        $requestCreated = DB::transaction(function () use (
            $data,
            $requestedModules,
            $actor,
            $auditTrail,
        ): bool {
            DB::table('roles')->where('key', Role::Admin->value)->lockForUpdate()->first();
            $isFirstAdmin = ! User::query()->where('role', Role::Admin->value)->exists();
            $modules = $isFirstAdmin ? AdminPermissionModules::moduleKeys() : $requestedModules;
            $isSuperAdmin = $isFirstAdmin || (bool) ($data['is_super_admin'] ?? false);
            $permissionKeys = AdminPermissionModules::permissionKeysFor($modules);

            if ($isSuperAdmin && array_diff(AdminPermissionModules::moduleKeys(), $modules) !== []) {
                throw ValidationException::withMessages([
                    'modules' => 'Admin utama harus memiliki seluruh hak akses modul.',
                ]);
            }

            $this->ensureDashboardPermission($permissionKeys, $isSuperAdmin);
            if ($actor->is_primary_admin || $isFirstAdmin) {
                $this->ensurePermissionsCanBeAssigned($permissionKeys, $actor);
            }
            $admin = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => Role::Admin,
                'is_active' => $isFirstAdmin || $actor->is_primary_admin,
                'is_super_admin' => $isFirstAdmin || $actor->is_primary_admin ? $isSuperAdmin : false,
                'is_primary_admin' => $isFirstAdmin,
                'permissions' => null,
            ]);

            $requiresApproval = ! $isFirstAdmin && ! $actor->is_primary_admin;

            $this->syncPermissionOverrides($admin, $requiresApproval ? [] : $permissionKeys);

            if ($requiresApproval) {
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $admin->getKey(),
                    'change_type' => 'admin_access',
                    'requested_changes' => [
                        'modules' => $modules,
                        'is_super_admin' => $isSuperAdmin,
                        'is_active' => true,
                    ],
                    'status' => 'pending',
                ]);
                $auditTrail->record('admin.access_change_requested', $admin, [
                    'modules' => $modules,
                    'is_super_admin' => $isSuperAdmin,
                    'new_account' => true,
                ], actor: $actor);
            } else {
                $auditTrail->record('admin.created', $admin, [
                'email' => $admin->email,
                'permissions' => $admin->effectivePermissionKeys(),
                ], actor: $actor);
            }

            return $requiresApproval;
        });

        return redirect()->route('admin.admins.index')->with(
            'status',
            $requestCreated
                ? 'Akun Administrator dibuat nonaktif. Permintaan hak akses menunggu persetujuan Admin Utama pertama.'
                : 'Akun Administrator berhasil dibuat.',
        );
    }

    public function edit(User $admin, Request $request): RedirectResponse
    {
        $actor = $request->user()->fresh();
        $this->ensureManageableAdmin($admin, $actor);

        return redirect()->route('admin.admins.index', ['edit' => $admin->getKey()]);
    }

    public function update(
        Request $request,
        User $admin,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        $actor = $request->user()->fresh();
        $this->ensureManageableAdmin($admin, $actor);
        $moduleKeys = AdminPermissionModules::moduleKeys();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)],
            'password' => ['nullable', 'string', 'min:12', 'max:255', 'confirmed'],
            'is_active' => ['sometimes', 'boolean'],
            'is_super_admin' => ['sometimes', 'boolean'],
            'modules' => ['sometimes', 'array', 'max:'.count($moduleKeys)],
            'modules.*' => ['string', 'distinct', Rule::in($moduleKeys)],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        $modules = $admin->is_primary_admin
            ? $moduleKeys
            : array_values(array_unique($data['modules'] ?? []));
        $permissionKeys = AdminPermissionModules::permissionKeysFor($modules);
        $isSuperAdmin = $admin->is_primary_admin || (array_key_exists('is_super_admin', $data)
            ? (bool) $data['is_super_admin']
            : $admin->is_super_admin);
        $isActive = $admin->is_primary_admin || (bool) ($data['is_active'] ?? $admin->is_active);

        if ($isSuperAdmin && array_diff($moduleKeys, $modules) !== []) {
            throw ValidationException::withMessages([
                'modules' => 'Admin utama harus memiliki seluruh hak akses modul.',
            ]);
        }

        $this->ensureDashboardPermission($permissionKeys, $isSuperAdmin);
        if ($actor->is_primary_admin) {
            $this->ensurePermissionsCanBeAssigned($permissionKeys, $actor, $admin->effectivePermissionKeys());
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $accessChangeRequested = DB::transaction(function () use (
            $data,
            $modules,
            $admin,
            $permissionKeys,
            $isSuperAdmin,
            $isActive,
            $actor,
            $request,
            $auditTrail,
        ): bool {
            $lockedAdmin = User::query()->whereKey($admin->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureManageableAdmin($lockedAdmin, $actor);
            $this->ensureSuperAdminAccessIsPreserved($lockedAdmin, $isActive, $isSuperAdmin, $actor);

            $before = [
                'name' => $lockedAdmin->name,
                'email' => $lockedAdmin->email,
                'is_active' => $lockedAdmin->is_active,
                'is_super_admin' => $lockedAdmin->is_super_admin,
                'permissions' => $lockedAdmin->effectivePermissionKeys(),
            ];
            $updates = [
                'name' => $data['name'],
                'email' => $data['email'],
            ];

            if (array_key_exists('password', $data)) {
                $updates['password'] = $data['password'];
            }

            $currentModules = $lockedAdmin->is_super_admin
                ? AdminPermissionModules::moduleKeys()
                : AdminPermissionModules::modulesForPermissionKeys($lockedAdmin->effectivePermissionKeys());
            $accessChanged = $lockedAdmin->is_active !== $isActive
                || $lockedAdmin->is_super_admin !== $isSuperAdmin
                || array_diff($currentModules, $modules) !== []
                || array_diff($modules, $currentModules) !== [];
            $requiresApproval = $accessChanged && ! $actor->is_primary_admin;

            if (! $requiresApproval) {
                $updates['is_active'] = $isActive;
                $updates['is_super_admin'] = $isSuperAdmin;
            }

            $lockedAdmin->fill($updates)->save();

            if (! $requiresApproval) {
                $this->syncPermissionOverrides($lockedAdmin, $permissionKeys);
            } elseif ($lockedAdmin->is_primary_admin) {
                throw ValidationException::withMessages([
                    'access_request' => 'Hak akses Admin Utama pertama tidak dapat diubah.',
                ]);
            } else {
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $lockedAdmin->getKey(),
                    'change_type' => 'admin_access',
                    'requested_changes' => [
                        'modules' => $modules,
                        'is_super_admin' => $isSuperAdmin,
                        'is_active' => $isActive,
                    ],
                    'status' => 'pending',
                ]);
            }

            $auditTrail->record('admin.updated', $lockedAdmin, [
                'before' => $before,
                'after' => [
                    'name' => $lockedAdmin->name,
                    'email' => $lockedAdmin->email,
                    'is_active' => $lockedAdmin->is_active,
                    'is_super_admin' => $lockedAdmin->is_super_admin,
                    'permissions' => $lockedAdmin->effectivePermissionKeys(),
                ],
                'access_change_requested' => $requiresApproval,
                'requested_modules' => $requiresApproval ? $modules : null,
            ], actor: $actor);

            return $requiresApproval;
        });

        return redirect()->route('admin.admins.index')->with(
            'status',
            $accessChangeRequested
                ? 'Data Administrator diperbarui. Perubahan akses menunggu persetujuan Admin Utama pertama.'
                : 'Data Administrator berhasil diperbarui.',
        );
    }

    public function toggleStatus(User $admin, Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $actor = $request->user()->fresh();
        $this->ensureManageableAdmin($admin, $actor);

        $requiresApproval = DB::transaction(function () use ($admin, $actor, $auditTrail): bool {
            $admin = User::query()->whereKey($admin->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureManageableAdmin($admin, $actor);
            $nextStatus = ! $admin->is_active;

            if (! $actor->is_primary_admin) {
                AdminAccessChangeRequest::create([
                    'requested_by' => $actor->getKey(),
                    'target_user_id' => $admin->getKey(),
                    'change_type' => 'admin_access',
                    'requested_changes' => [
                        'modules' => $admin->is_super_admin
                            ? AdminPermissionModules::moduleKeys()
                            : AdminPermissionModules::modulesForPermissionKeys($admin->effectivePermissionKeys()),
                        'is_super_admin' => $admin->is_super_admin,
                        'is_active' => $nextStatus,
                    ],
                    'status' => 'pending',
                ]);
                $auditTrail->record('admin.access_change_requested', $admin, [
                    'is_active' => $nextStatus,
                ], actor: $actor);

                return true;
            }

            $this->ensureSuperAdminAccessIsPreserved($admin, $nextStatus, $admin->is_super_admin, $actor);
            $admin->update(['is_active' => $nextStatus]);
            $auditTrail->record('admin.status_changed', $admin, ['is_active' => $nextStatus], actor: $actor);

            return false;
        });

        return back()->with(
            'status',
            $requiresApproval
                ? 'Permintaan perubahan status menunggu persetujuan Admin Utama pertama.'
                : 'Status Administrator berhasil diperbarui.',
        );
    }

    public function sendPasswordResetLink(User $admin, Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $this->ensureManageableAdmin($admin, $request->user());
        $status = Password::sendResetLink(['email' => $admin->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors(['email' => __($status)]);
        }

        $auditTrail->record('admin.password_reset_link_sent', $admin);

        return back()->with('status', 'Tautan reset kata sandi telah dikirim kepada Administrator.');
    }

    private function ensureManageableAdmin(User $admin, ?User $actor): void
    {
        abort_unless($admin->role === Role::Admin, 404);
        abort_unless($actor !== null && $actor->is_active, 403);
        abort_if($admin->is_primary_admin && ! $actor->is_primary_admin, 403);
    }

    private function ensureSuperAdminAccessIsPreserved(
        User $admin,
        bool $isActive,
        bool $isSuperAdmin,
        ?User $actor,
    ): void {
        if ($admin->is($actor) && ! $isActive) {
            throw ValidationException::withMessages([
                'is_active' => 'Akun Administrator yang sedang digunakan tidak dapat dinonaktifkan.',
            ]);
        }

        if (! $admin->is_super_admin || ! $admin->is_active || ($isActive && $isSuperAdmin)) {
            return;
        }

        $anotherActiveSuperAdminExists = User::query()
            ->where('role', Role::Admin->value)
            ->where('is_super_admin', true)
            ->where('is_active', true)
            ->where('id', '!=', $admin->getKey())
            ->lockForUpdate()
            ->exists();

        if (! $anotherActiveSuperAdminExists) {
            throw ValidationException::withMessages([
                'is_super_admin' => 'Admin utama aktif terakhir tidak dapat dinonaktifkan atau diturunkan.',
            ]);
        }
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function ensureDashboardPermission(array $permissionKeys, bool $isSuperAdmin): void
    {
        if ($isSuperAdmin || in_array('dashboard.view', $permissionKeys, true)) {
            return;
        }

        throw ValidationException::withMessages([
            'modules' => 'Administrator biasa harus memiliki akses Dashboard.',
        ]);
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function ensurePermissionsCanBeAssigned(
        array $permissionKeys,
        User $actor,
        array $currentPermissionKeys = [],
    ): void
    {
        $newPermissionKeys = array_values(array_diff($permissionKeys, $currentPermissionKeys));

        if (! $actor->canDelegatePermissions($newPermissionKeys)) {
            throw ValidationException::withMessages([
                'permissions' => 'Administrator hanya dapat memberikan permission yang menjadi kewenangannya.',
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function availableModules(User $actor): array
    {
        return AdminPermissionModules::moduleKeys();
    }

    /**
     * @param list<string> $permissionKeys
     */
    private function syncPermissionOverrides(User $admin, array $permissionKeys): void
    {
        $selected = array_fill_keys($permissionKeys, true);
        $overrides = [];

        foreach (AccessPermission::query()->get(['id', 'key']) as $permission) {
            $overrides[$permission->id] = [
                'is_granted' => isset($selected[$permission->key]),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $admin->permissionOverrides()->sync($overrides);
        $admin->clearPermissionCache();
    }
}
