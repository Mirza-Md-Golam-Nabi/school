<?php

use App\Actions\SyncActingAdminRolePermissionsAction;
use App\Enums\Permissions\DocumentPermission;
use App\Enums\UserType;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Admin role প্রত্যয়নপত্র দেখা, দেওয়া ও বাতিলের অনুমতি পাবে। শ্রেণি শিক্ষকের
     * অনুমতিটি শুধু তৈরি হয়, কাউকে দেওয়া হয় না - স্কুল চাইলে Roles থেকে চালু করবে।
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::firstOrCreate([
            'name' => UserType::Admin->roleName(),
            'guard_name' => 'web',
        ]);

        foreach ($this->adminPermissions() as $name) {
            $admin->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }

        Permission::firstOrCreate(['name' => DocumentPermission::CLASS_TEACHER_ISSUE_CERTIFICATES->value, 'guard_name' => 'web']);

        if (Role::query()->where('name', 'acting_admin')->where('guard_name', 'web')->exists()) {
            app(SyncActingAdminRolePermissionsAction::class)->handle();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()
            ->whereIn('name', [...$this->adminPermissions(), DocumentPermission::CLASS_TEACHER_ISSUE_CERTIFICATES->value])
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Permission $permission) => $permission->delete());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return list<string>
     */
    private function adminPermissions(): array
    {
        return [
            DocumentPermission::VIEW_STUDENT_CERTIFICATES->value,
            DocumentPermission::ISSUE_STUDENT_CERTIFICATES->value,
            DocumentPermission::CANCEL_STUDENT_CERTIFICATES->value,
        ];
    }
};
