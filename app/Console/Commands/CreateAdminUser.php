<?php

namespace App\Console\Commands;

use App\Models\SalesCrm\User;
use App\Support\SalesCrmRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('admin:create {email : Login email} {--name= : Full name} {--role=admin : Role to assign (admin, hr or finance)} {--password= : Password (prompted when omitted)} {--force : Skip the confirmation prompt}')]
#[Description('Create an HRMS login user in the Sales CRM database and assign a login role')]
class CreateAdminUser extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $role = Str::lower(trim((string) $this->option('role')));

        if (! in_array($role, SalesCrmRoles::LOGIN_ROLES, true)) {
            $this->error('The role must be one of: '.implode(', ', SalesCrmRoles::LOGIN_ROLES).'.');

            return self::FAILURE;
        }

        $sales = DB::connection('salescrm');

        if (! $sales->table('roles')->where('name', $role)->exists()) {
            $this->error("The \"{$role}\" role does not exist in the Sales CRM database.");

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('A user with this email already exists. Assign the role from the employee edit page instead.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));

        if ($name === '') {
            $name = trim((string) $this->ask('Full name'));
        }

        $password = $this->option('password');

        if (! is_string($password) || $password === '') {
            $password = (string) $this->secret('Password');

            if ($password !== (string) $this->secret('Confirm password')) {
                $this->error('The passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $database = (string) config('database.connections.salescrm.database');

        if (
            ! $this->option('force')
            && ! $this->confirm("Create \"{$email}\" with the {$role} role in the \"{$database}\" Sales CRM database?")
        ) {
            $this->info('Cancelled. No user was created.');

            return self::SUCCESS;
        }

        $user = $sales->transaction(function () use ($name, $email, $password, $role): User {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
            ]);

            SalesCrmRoles::assignRoles($user->id, [$role]);

            return $user;
        });

        $this->info("Created {$role} user #{$user->id} ({$email}).");

        return self::SUCCESS;
    }
}
