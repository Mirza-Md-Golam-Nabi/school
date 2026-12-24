<?php

use App\Enums\Permissions\FeePermission;
use App\Enums\Permissions\ProfilePermission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * শ্রেণি শিক্ষকের নতুন কাজগুলোর অনুমতি তৈরি হয় - ইনভয়েস তৈরি, মওকুফ ও নিজের
     * ক্লাসে promote। কোনো role-কে দেওয়া হয় না: admin Roles থেকে চালু করবেন।
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissionNames() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()
            ->whereIn('name', $this->permissionNames())
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Permission $permission) => $permission->delete());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return list<string>
     */
    private function permissionNames(): array
    {
        return [
            FeePermission::GENERATE_FEE_INVOICES->value,
            FeePermission::WAIVE_FEE_INVOICES->value,
            ProfilePermission::CLASS_TEACHER_PROMOTE_STUDENTS->value,
        ];
    }
};
