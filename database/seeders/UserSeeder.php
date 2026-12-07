<?php

namespace Database\Seeders;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedSuperAdmin();

            return;
        }

        $user_types = UserType::cases();

        foreach ($user_types as $user_type) {
            $is_super_admin = $user_type === UserType::SuperAdmin;

            $email = $user_type->value.'@school.com';

            $user = User::firstOrCreate(
                ['email' => $email],
                User::factory()->raw([
                    'email' => $email,
                    'user_type' => $user_type,
                    'is_super_admin' => $is_super_admin,
                    'is_active' => true,
                ])
            );

            if (! $user->hasRole($user_type->roleName())) {
                $user->assignRole($user_type->roleName());
            }
        }
    }

    /**
     * Production only gets the super-admin account, with fixed
     * credentials and no Faker dependency.
     *
     * deploy.sh runs db:seed on every deploy, so the account is made only
     * when no super admin exists yet - once one does, its email and
     * password are never reset back to the defaults.
     */
    private function seedSuperAdmin(): void
    {
        if (User::query()->where('is_super_admin', true)->exists()) {
            return;
        }

        $user = User::create([
            'email' => UserType::SuperAdmin->value.'@school.com',
            'name' => 'Super Admin',
            'password' => Hash::make('password'),
            'user_type' => UserType::SuperAdmin,
            'is_super_admin' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $user->assignRole('super-admin');
    }
}
