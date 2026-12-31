<?php

namespace App\Support;

use App\Enums\Permissions\AcademicPermission;
use App\Enums\Permissions\AttendancePermission;
use App\Enums\Permissions\DocumentPermission;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\StudentProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;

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

    /**
     * Whether the user may download the class's monthly attendance report. The
     * attendance permission opens every class only to admin-panel users: a
     * teacher can hold it for marking attendance, and still gets the report
     * of nobody's class but their own.
     */
    public static function canDownloadAttendanceReportOf(User $user, int $classId): bool
    {
        return static::isClassTeacherOf($user, $classId)
            || ($user->can(AttendancePermission::VIEW_ATTENDANCE->value) && $user->canAccessPanel(Filament::getPanel('admin')));
    }

    /**
     * Whether the user may issue certificates to the student: with the admin
     * permission to anyone, or as their class teacher while the admin gives
     * the role that permission.
     */
    public static function canIssueCertificatesTo(User $user, StudentProfile $student): bool
    {
        return $user->can(DocumentPermission::ISSUE_STUDENT_CERTIFICATES->value)
            || static::canHandleOwnClassCertificatesOf($user, $student);
    }

    /**
     * Whether the user may see and print the student's certificates.
     */
    public static function canSeeCertificatesOf(User $user, StudentProfile $student): bool
    {
        return $user->can(DocumentPermission::VIEW_STUDENT_CERTIFICATES->value)
            || static::canHandleOwnClassCertificatesOf($user, $student);
    }

    private static function canHandleOwnClassCertificatesOf(User $user, StudentProfile $student): bool
    {
        return $user->can(DocumentPermission::CLASS_TEACHER_ISSUE_CERTIFICATES->value)
            && static::isClassTeacherOf($user, $student->current_class_id);
    }

    /**
     * Whether the user may enter the marks of every subject of the exam as its
     * class teacher - only while the admin gives the role that permission.
     */
    public static function canEnterAllMarksOf(User $user, Exam $exam): bool
    {
        return $user->can(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value)
            && static::isClassTeacherOf($user, $exam->class_id);
    }

    /**
     * Whether a teacher may enter this subject's marks in the exam: the one
     * assigned to teach it in the exam's class and session, or the class
     * teacher allowed to enter every subject's.
     */
    public static function canEnterMarksOf(User $user, Exam $exam, int $subjectId): bool
    {
        if ($user->teacherProfile?->isAssignedToTeach($exam->class_id, $subjectId, $exam->session_year)) {
            return true;
        }

        return static::canEnterAllMarksOf($user, $exam)
            && $exam->subjectConfigs()->where('subject_id', $subjectId)->exists();
    }

    /**
     * IDs of the classes the user has ever been assigned to teach a subject in.
     *
     * @return list<int>
     */
    public static function taughtClassIds(?User $user): array
    {
        $teacherId = $user?->teacherProfile?->id;

        if (! $teacherId) {
            return [];
        }

        return TeacherSubject::query()
            ->where('teacher_id', $teacherId)
            ->distinct()
            ->pluck('class_id')
            ->map(fn (mixed $classId): int => (int) $classId)
            ->all();
    }

    /**
     * Whether a teacher may see the exam's results (merit rankings, tabulation
     * sheet, exam report, marksheets): the class teacher of its class always,
     * any other teacher of that class only once the result is published.
     */
    public static function canSeeResultsOf(User $user, Exam $exam): bool
    {
        if (static::isClassTeacherOf($user, $exam->class_id)) {
            return true;
        }

        return $exam->is_published
            && in_array((int) $exam->class_id, static::taughtClassIds($user), true);
    }
}
