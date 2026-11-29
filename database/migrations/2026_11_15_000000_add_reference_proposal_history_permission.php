<?php

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permission = Permission::MasterDataProposalsView;

        DB::table('permissions')->insertOrIgnore([
            'key' => $permission->value,
            'label' => $permission->label(),
            'group' => $permission->group(),
            'description' => null,
            'is_system' => true,
            'is_administrator_only' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('key', $permission->value)->value('id');

        if ($permissionId === null) {
            throw new RuntimeException('Permission riwayat pengajuan data referensi gagal dibuat.');
        }

        DB::table('role_has_permissions')->insertOrIgnore([
            'role_key' => Role::Operational->value,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $submitPermissionId = DB::table('permissions')
            ->where('key', Permission::MasterDataProposalsSubmit->value)
            ->value('id');

        if ($submitPermissionId !== null) {
            $existingSubmitOverrides = DB::table('user_has_permissions')
                ->where('permission_id', $submitPermissionId)
                ->get(['user_id', 'is_granted']);

            foreach ($existingSubmitOverrides as $submitOverride) {
                DB::table('user_has_permissions')->updateOrInsert(
                    [
                        'user_id' => $submitOverride->user_id,
                        'permission_id' => $permissionId,
                    ],
                    [
                        'is_granted' => (bool) $submitOverride->is_granted,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                );
            }
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('key', Permission::MasterDataProposalsView->value)
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('user_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
