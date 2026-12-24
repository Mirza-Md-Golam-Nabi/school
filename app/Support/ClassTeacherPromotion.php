<?php

namespace App\Support;

use App\Enums\Permissions\ProfilePermission;
use App\Enums\PromotionStatus;
use App\Models\Classes;
use App\Models\Section;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which students a class teacher may promote into their own class: the
 * class teacher of a class takes the class right below it (Class 9's teacher
 * takes Class 8), into any section; a section's class teacher takes the same
 * students, but only into their own section. Moving from school into college
 * (Class 10 → 11) is left to the admin.
 */
class ClassTeacherPromotion
{
    /**
     * The classes the user may promote into, each with the class below it
     * and the sections allowed (null = any section).
     *
     * @return Collection<int, array{target: Classes, source: Classes, section_ids: list<int>|null}>
     */
    public static function targetsFor(?User $user): Collection
    {
        $teacherId = $user?->teacherProfile?->id;

        if (! $teacherId || ! $user->can(ProfilePermission::CLASS_TEACHER_PROMOTE_STUDENTS->value)) {
            return collect();
        }

        $wholeClassIds = Classes::query()->where('class_teacher_id', $teacherId)->pluck('id')->all();
        $sectionsByClass = Section::query()
            ->active()
            ->where('class_teacher_id', $teacherId)
            ->whereNotIn('class_id', $wholeClassIds)
            ->get(['id', 'class_id'])
            ->groupBy('class_id');

        return Classes::active()
            ->whereIn('id', [...$wholeClassIds, ...$sectionsByClass->keys()->all()])
            ->orderBy('order')
            ->get()
            ->map(function (Classes $target) use ($wholeClassIds, $sectionsByClass): ?array {
                $source = static::sourceClassFor($target);

                if (! $source) {
                    return null;
                }

                return [
                    'target' => $target,
                    'source' => $source,
                    'section_ids' => in_array($target->id, $wholeClassIds, true)
                        ? null
                        : $sectionsByClass->get($target->id)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * The class whose students move up into this one - the active class
     * right below it - or null for the lowest class and for the first
     * college class.
     */
    public static function sourceClassFor(Classes $target): ?Classes
    {
        $source = Classes::active()
            ->where('order', '<', $target->order)
            ->orderByDesc('order')
            ->first();

        if (! $source || (AcademicSession::isCollege($target) && ! AcademicSession::isCollege($source))) {
            return null;
        }

        return $source;
    }

    /**
     * The user's target for students of this (source) class, if any.
     *
     * @return array{target: Classes, source: Classes, section_ids: list<int>|null}|null
     */
    public static function targetForSource(?User $user, int $sourceClassId): ?array
    {
        return static::targetsFor($user)->first(fn (array $target): bool => $target['source']->id === $sourceClassId);
    }

    /**
     * Whether the user may take back this student's latest promotion: one
     * they could have made themselves - Promoted out of the class below into
     * their class (and section).
     */
    public static function canUndo(?User $user, StudentProfile $student, StudentClassHistory $history): bool
    {
        return static::allows(
            static::targetForSource($user, (int) $history->class_id),
            $history->status,
            (int) $student->current_class_id,
            $student->current_section_id ? (int) $student->current_section_id : null,
        );
    }

    /**
     * Whether a promotion with this status into this class and section is
     * one the class teacher of the target may make: Promoted only, into
     * their class, and into their own section for a section's teacher.
     *
     * @param  array{target: Classes, source: Classes, section_ids: list<int>|null}|null  $target
     */
    public static function allows(?array $target, PromotionStatus|string|null $status, int $classId, ?int $sectionId): bool
    {
        $status = is_string($status) ? PromotionStatus::tryFrom($status) : $status;

        return $target !== null
            && $status === PromotionStatus::Promoted
            && $classId === $target['target']->id
            && ($target['section_ids'] === null || in_array($sectionId, $target['section_ids'], true));
    }
}
