<?php

namespace App\Actions;

use App\Enums\OptionalSubjectRole;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;

class SaveStudentOptionalSubjectsAction
{
    /**
     * একটা class-এর জন্য student-এর optional subject choice সেভ করে - একাধিক
     * main_optional (যেমন HSC Humanities-এ ৩টা) আর সর্বোচ্চ একটা extra_optional।
     * ওই class-এর যে choice আর নেই সেগুলো মুছে ফেলা হয়; অন্য class-এর choice
     * (promotion ইতিহাস) ছোঁয়া হয় না। একই subject দুই role-এ থাকতে পারে না,
     * তাই main-এ থাকা subject extra হিসেবে এলে বাদ পড়ে।
     *
     * @param  array<int, int|string|null>|int|string|null  $mainOptionalSubjectIds
     */
    public function handle(
        StudentProfile $student,
        int $classId,
        int $groupId,
        array|int|string|null $mainOptionalSubjectIds,
        int|string|null $extraOptionalSubjectId,
    ): void {
        $roleBySubjectId = collect(self::normalizeIds($mainOptionalSubjectIds))
            ->mapWithKeys(fn (int $subjectId): array => [$subjectId => OptionalSubjectRole::MainOptional]);

        if (filled($extraOptionalSubjectId) && ! $roleBySubjectId->has((int) $extraOptionalSubjectId)) {
            $roleBySubjectId->put((int) $extraOptionalSubjectId, OptionalSubjectRole::ExtraOptional);
        }

        StudentOptionalSubject::query()
            ->where('student_id', $student->id)
            ->where('class_id', $classId)
            ->whereNotIn('subject_id', $roleBySubjectId->keys())
            ->get()
            ->each->delete();

        foreach ($roleBySubjectId as $subjectId => $role) {
            StudentOptionalSubject::updateOrCreate(
                ['student_id' => $student->id, 'class_id' => $classId, 'subject_id' => $subjectId],
                ['group_id' => $groupId, 'role' => $role],
            );
        }
    }

    /**
     * Form, import বা পুরনো single-value key - যেভাবেই আসুক, main optional
     * subject ID-গুলো একটা পরিষ্কার int list-এ আনে।
     *
     * @param  array<int, int|string|null>|int|string|null  $subjectIds
     * @return list<int>
     */
    public static function normalizeIds(array|int|string|null $subjectIds): array
    {
        return collect(is_array($subjectIds) ? $subjectIds : [$subjectIds])
            ->filter(fn (mixed $subjectId): bool => filled($subjectId))
            ->map(fn (mixed $subjectId): int => (int) $subjectId)
            ->unique()
            ->values()
            ->all();
    }
}
