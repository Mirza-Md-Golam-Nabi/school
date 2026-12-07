<?php

namespace Database\Seeders;

use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * In production deploy.sh runs this on every deploy, so every seeder
     * here must be safe to run again: add only what is missing and never
     * overwrite what the school changed in the admin panel.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            ActingAdminRoleSeeder::class,
            UserSeeder::class,
            DocumentSettingsSeeder::class,
            SmsVendorSeeder::class,
        ]);
    }
}
