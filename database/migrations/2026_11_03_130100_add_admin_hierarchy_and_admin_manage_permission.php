<?php

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_super_admin')->default(false);
            });
        }

        if (! Schema::hasIndex('users', ['is_super_admin'])) {
            Schema::table('users', function (Blueprint $table): void {
                $table->index('is_super_admin');
            });
        }

        $primaryAdministratorId = DB::table('users')
            ->where('role', Role::Admin->value)
            ->orderBy('id')
            ->value('id');

        if ($primaryAdministratorId !== null) {
            DB::table('users')
                ->where('id', $primaryAdministratorId)
                ->update(['is_super_admin' => true]);
        }

        DB::table('permissions')->insertOrIgnore([
            'key' => Permission::AdminsManage->value,
            'label' => Permission::AdminsManage->label(),
            'group' => Permission::AdminsManage->group(),
            'description' => 'Membuat dan mengelola akun Administrator non-utama.',
            'is_system' => true,
            'is_administrator_only' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('key', Permission::AdminsManage->value)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('user_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
