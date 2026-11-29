<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'create:admin';

    protected $description = 'Create the first administrator or reset the existing account.';

    public function handle(): int
    {
        $administrators = User::query()
            ->where('role', Role::Admin->value)
            ->orderBy('id')
            ->get();

        if ($administrators->count() > 1) {
            $this->error('Multiple administrator accounts exist. Use the admin user-management page to manage them.');

            return self::FAILURE;
        }

        $existingAdministrator = $administrators->first();

        if ($existingAdministrator !== null && ! $this->confirm(
            'An administrator already exists. Reset its name, email, and password? Existing audit logs will be retained.',
            false,
        )) {
            $this->info('Administrator account was not changed.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Administrator name'));
        $email = mb_strtolower(trim((string) $this->ask('Administrator email')));
        $password = (string) $this->secret('Password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                $existingAdministrator === null
                    ? 'unique:users,email'
                    : Rule::unique('users', 'email')->ignore($existingAdministrator->getKey()),
            ],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $accountUpdated = DB::transaction(function () use ($name, $email, $password, $existingAdministrator): bool {
            if ($existingAdministrator !== null) {
                $user = User::query()
                    ->whereKey($existingAdministrator->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($user === null || $user->role !== Role::Admin) {
                    return false;
                }

                $user->fill([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                ])->save();

                app(AuditTrail::class)->record(
                    'user.admin_access_reset',
                    $user,
                    reason: 'Administrator credentials reset using the create:admin Artisan command.',
                );

                return true;
            }

            if (User::query()->where('role', Role::Admin->value)->lockForUpdate()->exists()) {
                return false;
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => Role::Admin,
                'is_active' => true,
                'is_super_admin' => true,
                'is_primary_admin' => true,
            ]);

            app(AuditTrail::class)->record('user.admin_bootstrapped', $user);

            return true;
        });

        if (! $accountUpdated) {
            $this->error('Administrator accounts changed while this command was running. Run the command again.');

            return self::FAILURE;
        }

        $this->info($existingAdministrator === null
            ? 'Administrator account created. No default credentials were stored in the project.'
            : 'Administrator credentials reset. Existing audit logs were retained.');

        return self::SUCCESS;
    }
}
