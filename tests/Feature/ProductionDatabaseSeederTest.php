<?php

use App\Models\SchoolSetting;
use App\Models\SmsVendorResponseCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Run db:seed the same way deploy.sh does on the server.
 */
function seedLikeDeploy(): void
{
    app()['env'] = 'production';

    test()->artisan('db:seed', ['--force' => true])->assertSuccessful();
}

it('creates roles, permissions, settings and only the super admin account on the first deploy', function () {
    seedLikeDeploy();

    $superAdmin = User::query()->sole();

    expect($superAdmin->email)->toBe('super_admin@school.com')
        ->and((bool) $superAdmin->is_super_admin)->toBeTrue()
        ->and($superAdmin->hasRole('super-admin'))->toBeTrue()
        ->and(Hash::check('password', $superAdmin->password))->toBeTrue()
        ->and(Role::query()->where('name', 'super_admin_acting')->exists())->toBeTrue()
        ->and(Permission::query()->count())->toBeGreaterThan(0)
        ->and(SchoolSetting::query()->where('key', 'school_logo')->exists())->toBeTrue()
        ->and(SmsVendorResponseCode::query()->count())->toBeGreaterThan(0);
});

it('never resets the super admin email or password on later deploys', function () {
    seedLikeDeploy();

    User::query()->sole()->update([
        'email' => 'principal@example.com',
        'password' => Hash::make('new-secret'),
    ]);

    seedLikeDeploy();

    $superAdmin = User::query()->sole();

    expect($superAdmin->email)->toBe('principal@example.com')
        ->and(Hash::check('new-secret', $superAdmin->password))->toBeTrue();
});

it('keeps school settings and role permissions changed in the admin panel on later deploys', function () {
    seedLikeDeploy();

    SchoolSetting::query()->where('key', 'school_address')->update(['value' => 'Dhaka']);
    $adminRole = Role::findByName('admin');
    $adminRole->syncPermissions([Permission::query()->first()]);

    seedLikeDeploy();

    expect(SchoolSetting::query()->where('key', 'school_address')->value('value'))->toBe('Dhaka')
        ->and($adminRole->fresh()->permissions)->toHaveCount(1);
});
