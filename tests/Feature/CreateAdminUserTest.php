<?php

use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    foreach (SalesCrmRoles::LOGIN_ROLES as $role) {
        if (! DB::connection('salescrm')->table('roles')->where('name', $role)->exists()) {
            DB::connection('salescrm')->table('roles')->insert([
                'name' => $role,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    SalesCrmUser::query()->where('email', 'like', '%@admin-command.test')->delete();
});

test('it creates a Sales CRM user that can sign in with the admin role', function () {
    $this->artisan('admin:create', [
        'email' => 'New.Admin@admin-command.test',
        '--name' => 'New Admin',
        '--password' => 'Str0ng-Passw0rd!',
        '--force' => true,
    ])->assertSuccessful();

    $user = SalesCrmUser::query()->where('email', 'new.admin@admin-command.test')->firstOrFail();

    expect(Hash::check('Str0ng-Passw0rd!', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(SalesCrmRoles::roleNamesForUser($user->id))->toBe(['admin'])
        ->and(SalesCrmRoles::userHasLoginAccess($user->id))->toBeTrue();
});

test('it can assign the hr role', function () {
    $this->artisan('admin:create', [
        'email' => 'hr.user@admin-command.test',
        '--name' => 'HR User',
        '--role' => 'hr',
        '--password' => 'Str0ng-Passw0rd!',
        '--force' => true,
    ])->assertSuccessful();

    $user = SalesCrmUser::query()->where('email', 'hr.user@admin-command.test')->firstOrFail();

    expect(SalesCrmRoles::roleNamesForUser($user->id))->toBe(['hr']);
});

test('it accepts a simple numeric password of at least 8 characters', function () {
    $this->artisan('admin:create', [
        'email' => 'simple@admin-command.test',
        '--name' => 'Simple Password',
        '--password' => '123456789',
        '--force' => true,
    ])->assertSuccessful();

    $user = SalesCrmUser::query()->where('email', 'simple@admin-command.test')->firstOrFail();

    expect(Hash::check('123456789', $user->password))->toBeTrue();
});

test('it does not create a user when the confirmation is declined', function () {
    $this->artisan('admin:create', [
        'email' => 'declined@admin-command.test',
        '--name' => 'Declined',
        '--password' => 'Str0ng-Passw0rd!',
    ])->expectsConfirmation(
        'Create "declined@admin-command.test" with the admin role in the "'
        .config('database.connections.salescrm.database').'" Sales CRM database?',
        'no',
    )->assertSuccessful();

    expect(SalesCrmUser::query()->where('email', 'declined@admin-command.test')->exists())->toBeFalse();
});

test('it refuses existing emails, unsupported roles and weak passwords', function () {
    SalesCrmUser::query()->create([
        'name' => 'Existing',
        'email' => 'existing@admin-command.test',
        'password' => 'Str0ng-Passw0rd!',
    ]);

    $this->artisan('admin:create', [
        'email' => 'existing@admin-command.test',
        '--name' => 'Existing',
        '--password' => 'Str0ng-Passw0rd!',
        '--force' => true,
    ])->assertFailed();

    $this->artisan('admin:create', [
        'email' => 'manager@admin-command.test',
        '--name' => 'Manager',
        '--role' => 'manager',
        '--password' => 'Str0ng-Passw0rd!',
        '--force' => true,
    ])->assertFailed();

    $this->artisan('admin:create', [
        'email' => 'weak@admin-command.test',
        '--name' => 'Weak',
        '--password' => 'abc',
        '--force' => true,
    ])->assertFailed();

    expect(SalesCrmUser::query()->whereIn('email', [
        'manager@admin-command.test',
        'weak@admin-command.test',
    ])->exists())->toBeFalse();
});
