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
        Schema::create('roles', function (Blueprint $table): void {
            $table->string('key', 32)->primary();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('label', 160);
            $table->string('group', 100)->index();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(true);
            $table->boolean('is_administrator_only')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->string('role_key', 32);
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['role_key', 'permission_id']);
            $table->foreign('role_key')->references('key')->on('roles')->cascadeOnUpdate()->restrictOnDelete();
        });

        Schema::create('user_has_permissions', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->boolean('is_granted');
            $table->timestamps();
            $table->primary(['user_id', 'permission_id']);
            $table->index(['permission_id', 'is_granted']);
        });

        $now = now();

        foreach (Role::cases() as $role) {
            DB::table('roles')->insert([
                'key' => $role->value,
                'name' => $role->label(),
                'description' => $this->roleDescription($role),
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionIds = [];

        foreach (Permission::cases() as $permission) {
            $permissionIds[$permission->value] = DB::table('permissions')->insertGetId([
                'key' => $permission->value,
                'label' => $permission->label(),
                'group' => $permission->group(),
                'description' => null,
                'is_system' => true,
                'is_administrator_only' => $permission->isAdministratorOnly(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($permission->roles() as $role) {
                DB::table('role_has_permissions')->insert([
                    'role_key' => $role->value,
                    'permission_id' => $permissionIds[$permission->value],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $this->migrateLegacyUserPermissions($permissionIds, $now);
    }

    public function down(): void
    {
        Schema::dropIfExists('user_has_permissions');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }

    /**
     * @param array<string, int> $permissionIds
     */
    private function migrateLegacyUserPermissions(array $permissionIds, \Illuminate\Support\Carbon $now): void
    {
        if (! Schema::hasColumn('users', 'permissions')) {
            return;
        }

        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $legacyPermissions = is_array($user->permissions)
                ? $user->permissions
                : json_decode((string) $user->permissions, true);

            if (! is_array($legacyPermissions)) {
                continue;
            }

            foreach (array_unique($legacyPermissions) as $permissionKey) {
                $permissionId = $permissionIds[$permissionKey] ?? null;

                if ($permissionId === null) {
                    continue;
                }

                DB::table('user_has_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission_id' => $permissionId,
                    'is_granted' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function roleDescription(Role $role): string
    {
        return match ($role) {
            Role::Admin => 'Mengelola akun, role, permission, dan konfigurasi sistem.',
            Role::Operational => 'Mengelola jadwal, transaksi, master data, dokumen, dan administrasi vendor.',
            Role::Weighing => 'Mencatat penimbangan dan mengajukan koreksi hasil timbang.',
            Role::Supervisor => 'Memeriksa dokumen dan hasil timbang serta memutuskan persetujuan.',
        };
    }
};
