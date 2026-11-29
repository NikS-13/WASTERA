<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Support\AdminPermissionModules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_primary_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_primary_admin')->default(false)->index();
            });
        }

        $now = now();

        foreach (Permission::cases() as $permission) {
            if (! $permission->isAccountSpecific()) {
                continue;
            }

            DB::table('permissions')->insertOrIgnore([
                'key' => $permission->value,
                'label' => $permission->label(),
                'group' => $permission->group(),
                'description' => null,
                'is_system' => true,
                'is_administrator_only' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->migrateLegacyAdministratorPermissions();
        $this->markFirstAdministratorAsPrimary();

        if (! Schema::hasTable('admin_access_change_requests')) {
            Schema::create('admin_access_change_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('target_user_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('target_role_key', 32)->nullable();
                $table->string('change_type', 32);
                $table->json('requested_changes');
                $table->string('status', 16)->default('pending')->index();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('review_note')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->foreign('target_role_key')->references('key')->on('roles')->cascadeOnUpdate()->restrictOnDelete();
                $table->index(['target_user_id', 'status']);
                $table->index(['requested_by', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_access_change_requests');

        $modulePermissionKeys = array_map(
            static fn (Permission $permission): string => $permission->value,
            array_filter(Permission::cases(), static fn (Permission $permission): bool => $permission->isAccountSpecific()),
        );
        $permissionIds = DB::table('permissions')
            ->whereIn('key', $modulePermissionKeys)
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('user_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        if (Schema::hasColumn('users', 'is_primary_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_primary_admin');
            });
        }
    }

    private function migrateLegacyAdministratorPermissions(): void
    {
        foreach (DB::table('users')->where('role', Role::Admin->value)->pluck('id') as $userId) {
            foreach (AdminPermissionModules::legacyPermissionSplits() as $legacyKey => $moduleKeys) {
                $isGranted = $this->administratorHasPermission((int) $userId, $legacyKey);

                foreach ($moduleKeys as $moduleKey) {
                    $permissionId = DB::table('permissions')->where('key', $moduleKey)->value('id');

                    if ($permissionId === null) {
                        continue;
                    }

                    DB::table('user_has_permissions')->insertOrIgnore([
                        'user_id' => $userId,
                        'permission_id' => $permissionId,
                        'is_granted' => $isGranted,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    private function administratorHasPermission(int $userId, string $permissionKey): bool
    {
        $permissionId = DB::table('permissions')->where('key', $permissionKey)->value('id');

        if ($permissionId === null) {
            return false;
        }

        $override = DB::table('user_has_permissions')
            ->where('user_id', $userId)
            ->where('permission_id', $permissionId)
            ->first(['is_granted']);

        if ($override !== null) {
            return (bool) $override->is_granted;
        }

        return DB::table('role_has_permissions')
            ->where('role_key', Role::Admin->value)
            ->where('permission_id', $permissionId)
            ->exists();
    }

    private function markFirstAdministratorAsPrimary(): void
    {
        $primaryAdminId = DB::table('users')
            ->where('role', Role::Admin->value)
            ->whereRaw('LOWER(email) = ?', ['nikko.suardi13@gmail.com'])
            ->orderBy('id')
            ->value('id');

        $primaryAdminId ??= DB::table('users')
            ->where('role', Role::Admin->value)
            ->orderBy('id')
            ->value('id');

        if ($primaryAdminId === null) {
            return;
        }

        DB::table('users')
            ->where('role', Role::Admin->value)
            ->update(['is_primary_admin' => false]);

        DB::table('users')
            ->where('id', $primaryAdminId)
            ->update([
                'is_primary_admin' => true,
                'is_super_admin' => true,
                'is_active' => true,
            ]);
    }
};
