<?php

namespace App\Filament\Teacher\Concerns;

use App\Models\StudentProfile;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * A teacher-panel resource the class teacher uses for their own classes
 * only (Fee Structures, Student Discounts): shown with the permission and
 * a class of their own, and the checks its pages use against a tampered
 * class or student.
 */
trait LimitsToOwnClasses
{
    use ScopesToClassTeacherStudents;

    public static function canViewAny(): bool
    {
        return static::getViewAnyAuthorizationResponse()->allowed() && static::ownClassIds() !== [];
    }

    /**
     * @return array<int, int>
     */
    public static function ownClassIds(): array
    {
        return static::currentTeacherClassIds();
    }

    public static function isOwnClass(mixed $classId): bool
    {
        return in_array((int) $classId, static::ownClassIds(), true);
    }

    public static function isOwnStudent(mixed $studentId): bool
    {
        return filled($studentId) && StudentProfile::query()
            ->whereKey($studentId)
            ->whereIn('current_class_id', static::ownClassIds())
            ->exists();
    }

    /**
     * Stops the save with a danger notification when the record is not the
     * teacher's own.
     */
    public static function haltUnlessOwn(bool $isOwn, string $message): void
    {
        if ($isOwn) {
            return;
        }

        Notification::make()
            ->danger()
            ->title($message)
            ->send();

        throw new Halt;
    }
}
