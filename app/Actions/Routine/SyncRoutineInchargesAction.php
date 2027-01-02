<?php

namespace App\Actions\Routine;

use App\Enums\Permissions\RoutinePermission;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\PermissionRegistrar;

class SyncRoutineInchargesAction
{
    /**
     * The permissions a routine in-charge teacher is given directly.
     *
     * @var list<RoutinePermission>
     */
    public const PERMISSIONS = [
        RoutinePermission::VIEW_CLASS_ROUTINES,
        RoutinePermission::MANAGE_CLASS_ROUTINES,
    ];

    /**
     * The teachers who are routine in-charges now.
     *
     * @return Collection<int, TeacherProfile>
     */
    public function current(): Collection
    {
        $userIds = User::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', RoutinePermission::MANAGE_CLASS_ROUTINES->value))
            ->pluck('id');

        return TeacherProfile::query()->whereIn('user_id', $userIds)->with('user.permissions')->get();
    }

    /**
     * Make exactly these teachers routine in-charges: the chosen ones get the
     * permissions directly on their account, every other teacher who had them
     * directly loses them. Permissions that come from a role are not touched.
     *
     * @param  list<int|string>  $teacherProfileIds
     */
    public function handle(array $teacherProfileIds): void
    {
        $chosenUserIds = TeacherProfile::query()
            ->whereIn('id', $teacherProfileIds)
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id);

        foreach ($this->current() as $teacher) {
            if (! $chosenUserIds->contains((int) $teacher->user_id)) {
                $teacher->user?->revokePermissionTo($this->permissionNames());
            }
        }

        User::query()->whereIn('id', $chosenUserIds)->with('permissions')->get()
            ->each(fn (User $user) => $user->givePermissionTo($this->permissionNames()));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Take the in-charge permissions back from one teacher, leaving the others.
     */
    public function remove(int $teacherProfileId): void
    {
        $this->current()->find($teacherProfileId)?->user?->revokePermissionTo($this->permissionNames());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return list<string>
     */
    private function permissionNames(): array
    {
        return array_map(fn (RoutinePermission $permission): string => $permission->value, self::PERMISSIONS);
    }
}
