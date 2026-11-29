<?php

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach ([
                Permission::MasterDataManage,
                Permission::MasterDataProposalsSubmit,
                Permission::MasterDataProposalsReview,
            ] as $permission) {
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

                DB::table('permissions')
                    ->where('key', $permission->value)
                    ->update([
                        'label' => $permission->label(),
                        'group' => $permission->group(),
                        'is_administrator_only' => $permission->isAdministratorOnly(),
                        'updated_at' => $now,
                    ]);
            }

            $this->synchronizeRoleGrants(Permission::MasterDataManage, [Role::Admin]);
            $this->synchronizeRoleGrants(Permission::MasterDataProposalsSubmit, [Role::Operational]);
            $this->synchronizeRoleGrants(Permission::MasterDataProposalsReview, [Role::Admin]);
            $this->removeMismatchedUserOverrides(Permission::MasterDataManage, Role::Admin);
            $this->removeMismatchedUserOverrides(Permission::MasterDataProposalsSubmit, Role::Operational);
            $this->removeMismatchedUserOverrides(Permission::MasterDataProposalsReview, Role::Admin);
            DB::table('roles')->where('key', Role::Operational->value)->update([
                'description' => 'Mengelola jadwal, transaksi, dokumen, dan pengajuan perubahan data referensi.',
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $manageId = DB::table('permissions')
                ->where('key', Permission::MasterDataManage->value)
                ->value('id');

            if ($manageId !== null) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_key' => Role::Operational->value,
                    'permission_id' => $manageId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ([Permission::MasterDataProposalsSubmit, Permission::MasterDataProposalsReview] as $permission) {
                $permissionId = DB::table('permissions')->where('key', $permission->value)->value('id');

                if ($permissionId !== null) {
                    DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
                    DB::table('user_has_permissions')->where('permission_id', $permissionId)->delete();
                    DB::table('permissions')->where('id', $permissionId)->delete();
                }
            }

            $manageId = DB::table('permissions')
                ->where('key', Permission::MasterDataManage->value)
                ->value('id');

            if ($manageId !== null) {
                DB::table('permissions')->where('id', $manageId)->update(['is_administrator_only' => false]);
            }
            DB::table('roles')->where('key', Role::Operational->value)->update([
                'description' => 'Mengelola jadwal, transaksi, master data, dokumen, dan administrasi vendor.',
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * @param list<Role> $roles
     */
    private function synchronizeRoleGrants(Permission $permission, array $roles): void
    {
        $permissionId = DB::table('permissions')->where('key', $permission->value)->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')
            ->where('permission_id', $permissionId)
            ->whereNotIn('role_key', array_map(fn (Role $role): string => $role->value, $roles))
            ->delete();

        foreach ($roles as $role) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_key' => $role->value,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function removeMismatchedUserOverrides(Permission $permission, Role $allowedRole): void
    {
        $permissionId = DB::table('permissions')->where('key', $permission->value)->value('id');

        if ($permissionId !== null) {
            DB::table('user_has_permissions')
                ->where('user_has_permissions.permission_id', $permissionId)
                ->whereIn('user_id', DB::table('users')
                    ->select('id')
                    ->where('role', '!=', $allowedRole->value))
                ->delete();
        }
    }
};
