<?php

use App\Actions\SyncActingAdminRolePermissionsAction;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Each new Account Transfers permission and the Fund Transactions
     * permission whose holders get it by default.
     *
     * @var array<string, string>
     */
    private const DEFAULT_GRANTS = [
        'view_account_transfers' => 'view_fund_transactions',
        'create_account_transfers' => 'create_fund_transactions',
        'edit_account_transfers' => 'edit_fund_transactions',
        'delete_account_transfers' => 'delete_fund_transactions',
    ];

    /**
     * যে role-এর Fund Transactions-এর অনুমতি আছে, সে Account Transfers-এর একই অনুমতি পাবে -
     * যাতে deploy-এর পর Roles-এ হাতে অনুমতি দিতে না হয়।
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::DEFAULT_GRANTS as $transferPermission => $fundPermission) {
            $permission = Permission::firstOrCreate(['name' => $transferPermission, 'guard_name' => 'web']);

            Role::query()
                ->where('guard_name', 'web')
                ->whereHas('permissions', fn ($query) => $query->where('name', $fundPermission))
                ->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        if (Role::query()->where('name', 'acting_admin')->where('guard_name', 'web')->exists()) {
            app(SyncActingAdminRolePermissionsAction::class)->handle();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Permissions stay; only their role grants are taken back.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', array_keys(self::DEFAULT_GRANTS))
            ->get()
            ->each(fn (Permission $permission) => $permission->roles()->detach());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
