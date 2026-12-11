<?php

namespace App\Support;

use App\Models\Classes;
use App\Models\User;

/**
 * The one place that answers "which classes is this user class teacher of?"
 * - the teacher panel's class student pages and the student-data download
 * gates (see AppServiceProvider) all ask here.
 */
class ClassTeacherAccess
{
    /**
     * IDs of the classes the user is class teacher of; with a permission
     * column (e.g. `class_teacher_can_edit_students`), only the classes where
     * the admin keeps that switched on.
     *
     * @return list<int>
     */
    public static function classIds(?User $user, ?string $permissionColumn = null): array
    {
        $teacherId = $user?->teacherProfile?->id;

        if (! $teacherId) {
            return [];
        }

        return Classes::query()
            ->where('class_teacher_id', $teacherId)
            ->when($permissionColumn, fn ($query) => $query->where($permissionColumn, true))
            ->pluck('id')
            ->all();
    }

    public static function isClassTeacherOf(User $user, ?int $classId): bool
    {
        return $classId !== null && in_array($classId, static::classIds($user), true);
    }

    /**
     * Admin-panel users with the student-profile permission see every class's
     * student data; a class teacher sees only their own class's.
     */
    public static function canSeeStudentsOf(User $user, ?int $classId): bool
    {
        return $user->can('view_student_profiles') || static::isClassTeacherOf($user, $classId);
    }
}
