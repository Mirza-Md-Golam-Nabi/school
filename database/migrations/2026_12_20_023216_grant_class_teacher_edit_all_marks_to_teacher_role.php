<?php

use App\Enums\Permissions\AcademicPermission;
use App\Enums\UserType;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Teacher role ডিফল্টভাবে "Class Teacher Edit All Marks" অনুমতি পাবে - যাতে ক্লাস টিচার
     * নিজের ক্লাসের সব বিষয়ের মার্কস বদলাতে পারেন। একবারই দেওয়া হয়, তাই admin Roles থেকে
     * সরিয়ে দিলে আর ফিরে আসে না।
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value,
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => UserType::Teacher->roleName(),
            'guard_name' => 'web',
        ])->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The permission stays; only the teacher role's grant is taken back.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->where('name', UserType::Teacher->roleName())
            ->where('guard_name', 'web')
            ->first()
            ?->revokePermissionTo(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
