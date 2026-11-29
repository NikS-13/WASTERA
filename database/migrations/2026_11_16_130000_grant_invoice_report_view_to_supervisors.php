<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'invoices.reports')->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')->insertOrIgnore([
            'role_key' => Role::Supervisor->value,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'invoices.reports')->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')
            ->where('role_key', Role::Supervisor->value)
            ->where('permission_id', $permissionId)
            ->delete();
    }
};
