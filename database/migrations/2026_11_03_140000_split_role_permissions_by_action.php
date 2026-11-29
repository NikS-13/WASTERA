<?php

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private const LEGACY_PERMISSION_SPLITS = [
        'transactions.manage' => [
            'transport.create',
            'transport.update',
            'transport.submit',
        ],
        'approvals.decide' => [
            'verification.approve',
            'verification.reject',
            'verification.revision',
        ],
        'users.manage' => [
            'users.view',
            'users.create',
            'users.update',
            'users.deactivate',
        ],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach (Permission::cases() as $permission) {
                DB::table('permissions')->insertOrIgnore([
                    'key' => $permission->value,
                    'label' => $permission->label(),
                    'group' => $permission->group(),
                    'description' => null,
                    'is_system' => true,
                    'is_administrator_only' => $permission->isAdministratorOnly(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('permissions')
                ->where('key', Permission::ActivityView->value)
                ->update([
                    'label' => Permission::ActivityView->label(),
                    'group' => Permission::ActivityView->group(),
                    'is_administrator_only' => Permission::ActivityView->isAdministratorOnly(),
                    'updated_at' => $now,
                ]);

            foreach (self::LEGACY_PERMISSION_SPLITS as $legacyKey => $replacementKeys) {
                $this->movePermissionGrants($legacyKey, $replacementKeys);
            }

            $this->copyPermissionGrants('roles.manage', ['roles.view']);
            $this->copyPermissionGrants('reports.view', ['reports.export']);
            $this->copyPermissionGrants('invoices.reports', ['invoices.reports.export']);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::LEGACY_PERMISSION_SPLITS as $legacyKey => $replacementKeys) {
                $this->mergePermissionGrants($replacementKeys, $legacyKey);
            }

            $this->mergePermissionGrants(['roles.view'], 'roles.manage');
            $this->mergePermissionGrants(['reports.export'], 'reports.view');
            $this->mergePermissionGrants(['invoices.reports.export'], 'invoices.reports');
        });
    }

    /**
     * @param list<string> $replacementKeys
     */
    private function movePermissionGrants(string $legacyKey, array $replacementKeys): void
    {
        $this->copyPermissionGrants($legacyKey, $replacementKeys);

        $legacyPermissionId = DB::table('permissions')->where('key', $legacyKey)->value('id');

        if ($legacyPermissionId !== null) {
            DB::table('role_has_permissions')->where('permission_id', $legacyPermissionId)->delete();
            DB::table('user_has_permissions')->where('permission_id', $legacyPermissionId)->delete();
        }
    }

    /**
     * @param list<string> $targetKeys
     */
    private function copyPermissionGrants(string $sourceKey, array $targetKeys): void
    {
        $sourcePermissionId = DB::table('permissions')->where('key', $sourceKey)->value('id');

        if ($sourcePermissionId === null) {
            return;
        }

        $targetPermissionIds = DB::table('permissions')
            ->whereIn('key', $targetKeys)
            ->pluck('id', 'key');

        foreach (DB::table('role_has_permissions')->where('permission_id', $sourcePermissionId)->get(['role_key']) as $grant) {
            foreach ($targetKeys as $targetKey) {
                $targetPermissionId = $targetPermissionIds->get($targetKey);

                if ($targetPermissionId === null) {
                    continue;
                }

                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_key' => $grant->role_key,
                    'permission_id' => $targetPermissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach (DB::table('user_has_permissions')->where('permission_id', $sourcePermissionId)->get(['user_id', 'is_granted']) as $override) {
            foreach ($targetKeys as $targetKey) {
                $targetPermissionId = $targetPermissionIds->get($targetKey);

                if ($targetPermissionId === null) {
                    continue;
                }

                DB::table('user_has_permissions')->insertOrIgnore([
                    'user_id' => $override->user_id,
                    'permission_id' => $targetPermissionId,
                    'is_granted' => $override->is_granted,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * @param list<string> $sourceKeys
     */
    private function mergePermissionGrants(array $sourceKeys, string $targetKey): void
    {
        $targetPermissionId = DB::table('permissions')->where('key', $targetKey)->value('id');

        if ($targetPermissionId === null) {
            return;
        }

        $sourcePermissionIds = DB::table('permissions')
            ->whereIn('key', $sourceKeys)
            ->pluck('id');

        if ($sourcePermissionIds->isEmpty()) {
            return;
        }

        $roleKeys = DB::table('role_has_permissions')
            ->whereIn('permission_id', $sourcePermissionIds)
            ->distinct()
            ->pluck('role_key');

        foreach ($roleKeys as $roleKey) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_key' => $roleKey,
                'permission_id' => $targetPermissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $overrides = DB::table('user_has_permissions')
            ->whereIn('permission_id', $sourcePermissionIds)
            ->get(['user_id', 'is_granted'])
            ->groupBy('user_id');

        foreach ($overrides as $userId => $userOverrides) {
            DB::table('user_has_permissions')->insertOrIgnore([
                'user_id' => $userId,
                'permission_id' => $targetPermissionId,
                'is_granted' => $userOverrides->contains(fn (object $override): bool => (bool) $override->is_granted),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
