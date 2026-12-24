<?php

use App\Actions\SyncActingAdminRolePermissionsAction;
use App\Enums\Permissions\RoutinePermission;
use App\Enums\UserType;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Admin role ডিফল্টভাবে ক্লাস রুটিনের সব অনুমতি পাবে (দেখা, তৈরি/বদলানো, রুটিন ইনচার্জ বাছাই)।
     * Teacher role কিছুই পায় না - admin যাকে "রুটিন ইনচার্জ" বানাবেন শুধু সেই শিক্ষক পাবেন।
     * একবারই দেওয়া হয় - admin Roles থেকে সরিয়ে দিলে আর ফিরে আসে না।
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::firstOrCreate([
            'name' => UserType::Admin->roleName(),
            'guard_name' => 'web',
        ]);

        foreach (RoutinePermission::cases() as $permission) {
            $admin->givePermissionTo(Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']));
        }

        if (Role::query()->where('name', 'acting_admin')->where('guard_name', 'web')->exists()) {
            app(SyncActingAdminRolePermissionsAction::class)->handle();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The permissions stay; only the admin role's grants are taken back.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::query()
            ->where('name', UserType::Admin->roleName())
            ->where('guard_name', 'web')
            ->first();

        foreach (RoutinePermission::cases() as $permission) {
            if ($admin?->hasPermissionTo($permission->value)) {
                $admin->revokePermissionTo($permission->value);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
