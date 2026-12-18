<?php

use App\Enums\Permissions\FaqPermission;
use App\Models\Permission;
use Database\Seeders\ActingAdminRoleSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

it('lets later seeders use a permission added in this deploy even when the permission cache is stale', function () {
    // A deploy before the new permission existed: the permission list is cached without it.
    Model::withoutEvents(fn () => $this->seed(PermissionSeeder::class));
    Permission::where('name', FaqPermission::VIEW_FAQS->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    app(PermissionRegistrar::class)->getPermissions();

    // The next deploy runs DatabaseSeeder, which mutes model events (WithoutModelEvents).
    Model::withoutEvents(fn () => $this->seed([PermissionSeeder::class, ActingAdminRoleSeeder::class]));

    expect(Role::findByName('super_admin_acting')->hasPermissionTo(FaqPermission::VIEW_FAQS->value))->toBeTrue();
});
