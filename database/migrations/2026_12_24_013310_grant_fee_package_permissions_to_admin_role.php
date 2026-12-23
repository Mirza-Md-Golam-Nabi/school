<?php

use App\Actions\SyncActingAdminRolePermissionsAction;
use App\Enums\Permissions\FeePermission;
use App\Enums\UserType;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Admin role ডিফল্টভাবে Fee Package-এর সব অনুমতি ও পুরনো বকেয়া মওকুফের অনুমতি পাবে।
     * একবারই দেওয়া হয় - admin Roles থেকে সরিয়ে দিলে আর ফিরে আসে না।
     *
     * @var list<FeePermission>
     */
    private const PERMISSIONS = [
        FeePermission::VIEW_FEE_PACKAGES,
        FeePermission::CREATE_FEE_PACKAGES,
        FeePermission::EDIT_FEE_PACKAGES,
        FeePermission::DELETE_FEE_PACKAGES,
        FeePermission::WAIVE_PREVIOUS_FEE_DUES,
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::firstOrCreate([
            'name' => UserType::Admin->roleName(),
            'guard_name' => 'web',
        ]);

        foreach (self::PERMISSIONS as $permission) {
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

        foreach (self::PERMISSIONS as $permission) {
            if ($admin?->hasPermissionTo($permission->value)) {
                $admin->revokePermissionTo($permission->value);
            }
        }

        if (Role::query()->where('name', 'acting_admin')->where('guard_name', 'web')->exists()) {
            app(SyncActingAdminRolePermissionsAction::class)->handle();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
