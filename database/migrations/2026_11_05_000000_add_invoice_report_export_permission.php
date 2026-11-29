<?php

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $permission = Permission::InvoiceReportsExport;
            $now = now();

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

            $this->copyPermissionGrants(
                Permission::InvoiceReportsView->value,
                $permission->value,
            );
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $this->copyPermissionGrants(
                Permission::InvoiceReportsExport->value,
                Permission::InvoiceReportsView->value,
            );
        });
    }

    private function copyPermissionGrants(string $sourceKey, string $targetKey): void
    {
        $sourcePermissionId = DB::table('permissions')->where('key', $sourceKey)->value('id');
        $targetPermissionId = DB::table('permissions')->where('key', $targetKey)->value('id');

        if ($sourcePermissionId === null || $targetPermissionId === null) {
            return;
        }

        foreach (DB::table('role_has_permissions')->where('permission_id', $sourcePermissionId)->get(['role_key']) as $grant) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_key' => $grant->role_key,
                'permission_id' => $targetPermissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('user_has_permissions')->where('permission_id', $sourcePermissionId)->get(['user_id', 'is_granted']) as $override) {
            DB::table('user_has_permissions')->insertOrIgnore([
                'user_id' => $override->user_id,
                'permission_id' => $targetPermissionId,
                'is_granted' => $override->is_granted,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
