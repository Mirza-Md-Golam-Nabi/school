<?php

namespace App\Actions;

use App\Enums\OptionalSubjectRole;
use App\Enums\SubjectType;
use App\Models\ClassGroupSubject;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\Subject;
use Illuminate\Support\Collection;

class BuildStudentIdCardSubjectsAction
{
    /**
     * The marker printed after the student's additional (4th) subject.
     */
    public const ADDITIONAL_SUBJECT_MARKER = '(+)';

    /**
     * ID কার্ডে ছাপার জন্য student-এর group-এর বিষয়গুলো, কমা দিয়ে এক লাইনে:
     * group-এর নিজস্ব আবশ্যিক বিষয়, তারপর student-এর বাছাই করা main optional,
     * আর সবশেষে ৪র্থ (additional) বিষয় "(+)" চিহ্নসহ। পেপার (Chemistry 1st
     * Paper) তার মূল বিষয়ের নামে (Chemistry) একবারই আসে। group না থাকলে null।
     */
    public function handle(StudentProfile $student): ?string
    {
        if ($student->current_group_id === null || $student->current_class_id === null) {
            return null;
        }

        $student->loadMissing(['class.classGroupSubjects.subject.parent', 'optionalSubjects.subject.parent']);

        $choices = $student->optionalSubjects
            ->filter(fn (StudentOptionalSubject $choice): bool => (int) $choice->class_id === (int) $student->current_class_id);

        $additionalSubjects = $this->mainSubjects($choices->where('role', OptionalSubjectRole::ExtraOptional)->pluck('subject'));

        $groupSubjects = $this->mainSubjects(
            ($student->class?->classGroupSubjects ?? collect())
                ->filter(fn (ClassGroupSubject $record): bool => (int) $record->group_id === (int) $student->current_group_id
                    && $record->subject_type === SubjectType::Compulsory)
                ->pluck('subject'),
        );

        $mainOptionalSubjects = $this->mainSubjects($choices->where('role', OptionalSubjectRole::MainOptional)->pluck('subject'));

        $names = $groupSubjects
            ->merge($mainOptionalSubjects)
            ->unique('id')
            ->reject(fn (Subject $subject): bool => $additionalSubjects->contains('id', $subject->id))
            ->map(fn (Subject $subject): string => $subject->display_name)
            ->merge($additionalSubjects->map(fn (Subject $subject): string => $subject->display_name.self::ADDITIONAL_SUBJECT_MARKER));

        return $names->isEmpty() ? null : $names->implode(', ');
    }

    /**
     * Each paper swapped for its main subject, duplicates dropped, in the
     * school-wide subject order.
     *
     * @param  Collection<int, ?Subject>  $subjects
     * @return Collection<int, Subject>
     */
    private function mainSubjects(Collection $subjects): Collection
    {
        return $subjects
            ->filter()
            ->map(fn (Subject $subject): Subject => $subject->parent ?? $subject)
            ->unique('id')
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();
    }
}
