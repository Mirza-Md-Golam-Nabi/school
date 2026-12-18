<?php

namespace Database\Seeders;

use App\Enums\PermissionRegistry;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Ends by clearing Spatie's permission cache: DatabaseSeeder mutes model
     * events, so creating a permission does not clear it, and the seeders
     * after this one would otherwise not find a permission added in this deploy.
     */
    public function run(): void
    {
        foreach ((new PermissionRegistry)() as $permission_set) {
            foreach ($permission_set as $permission) {
                Permission::firstOrCreate([
                    'name' => $permission->value,
                    'guard_name' => 'web',
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
