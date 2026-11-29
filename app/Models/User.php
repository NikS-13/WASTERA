<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\Permission;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'is_super_admin', 'is_primary_admin', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>|null
     */
    private ?array $effectivePermissionKeysCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'is_primary_admin' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public function hasPermission(string|Permission $permission): bool
    {
        if ($this->is_super_admin) {
            return true;
        }

        $permissionKey = $permission instanceof Permission ? $permission->value : $permission;

        return in_array($permissionKey, $this->effectivePermissionKeys(), true);
    }

    /**
     * @param list<string> $permissionKeys
     */
    public function canDelegatePermissions(array $permissionKeys): bool
    {
        return $this->is_super_admin
            || array_diff($permissionKeys, $this->effectivePermissionKeys()) === [];
    }

    /**
     * @return list<string>
     */
    public function effectivePermissionKeys(): array
    {
        if ($this->effectivePermissionKeysCache !== null) {
            return $this->effectivePermissionKeysCache;
        }

        $role = $this->role instanceof Role ? $this->role->value : (string) $this->getRawOriginal('role');
        $permissions = [];

        if ($role !== '') {
            $roleGrants = DB::table('role_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_key', $role)
                ->pluck('permissions.key');

            foreach ($roleGrants as $permissionKey) {
                $permissions[$permissionKey] = true;
            }
        }

        $overrides = $this->permissionOverrides()
            ->get(['permissions.key', 'user_has_permissions.is_granted']);

        foreach ($overrides as $override) {
            if ((bool) $override->pivot->is_granted) {
                $permissions[$override->key] = true;
            } else {
                unset($permissions[$override->key]);
            }
        }

        $pending = array_keys($permissions);

        while ($pending !== []) {
            $permissionKey = array_pop($pending);
            $permission = Permission::tryFrom($permissionKey);

            if ($permission === null) {
                continue;
            }

            foreach ($permission->implies() as $impliedPermission) {
                if (! isset($permissions[$impliedPermission])) {
                    $permissions[$impliedPermission] = true;
                    $pending[] = $impliedPermission;
                }
            }
        }

        $this->effectivePermissionKeysCache = array_keys($permissions);

        return $this->effectivePermissionKeysCache;
    }

    public function clearPermissionCache(): void
    {
        $this->effectivePermissionKeysCache = null;
    }

    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(AccessPermission::class, 'user_has_permissions', 'user_id', 'permission_id')
            ->withPivot('is_granted')
            ->withTimestamps();
    }

    public function auditLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function requestedAccessChanges(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AdminAccessChangeRequest::class, 'requested_by');
    }

    public function accessChangeRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AdminAccessChangeRequest::class, 'target_user_id');
    }
}
