<?php

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<string, list<Permission>>
     */
    private const PERMISSIONS_TO_REVOKE = [
        'timbang' => [Permission::TransactionsView],
        'operasional' => [
            Permission::DocumentsVerify,
            Permission::ApprovalsAccess,
            Permission::VerificationApprove,
            Permission::VerificationReject,
            Permission::VerificationRevision,
        ],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS_TO_REVOKE as $roleKey => $permissions) {
            foreach ($permissions as $permission) {
                $permissionId = DB::table('permissions')
                    ->where('key', $permission->value)
                    ->value('id');

                if ($permissionId !== null) {
                    DB::table('role_has_permissions')
                        ->where('role_key', $roleKey)
                        ->where('permission_id', $permissionId)
                        ->delete();
                }
            }
        }
    }

    public function down(): void
    {
        $previousGrants = [
            Role::Weighing->value => [Permission::TransactionsView],
            Role::Operational->value => [
                Permission::DocumentsVerify,
                Permission::ApprovalsAccess,
                Permission::VerificationApprove,
                Permission::VerificationReject,
                Permission::VerificationRevision,
            ],
        ];

        foreach ($previousGrants as $roleKey => $permissions) {
            foreach ($permissions as $permission) {
                $permissionId = DB::table('permissions')
                    ->where('key', $permission->value)
                    ->value('id');

                if ($permissionId !== null) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'role_key' => $roleKey,
                        'permission_id' => $permissionId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }
};
