<?php

namespace App\Actions;

use App\Enums\OptionalSubjectRole;
use App\Enums\SubjectType;
use App\Models\StudentProfile;
use App\Models\Subject;
use Illuminate\Support\Collection;

class BuildStudentSubjectListAction
{
    /**
     * ছাত্রের প্রোফাইল পেজের বিষয় তালিকা: আবশ্যিক, group-এর বিষয় ও অতিরিক্ত বিষয়।
     * পত্র থাকা বিষয় (Biology) তার পত্রের নামে দেখায় (Biology 1st Paper, Biology 2nd Paper)।
     *
     * @return list<array{heading: string, subjects: Collection<int, string>, empty?: string, color: string, hideWhenEmpty: bool}>
     */
    public function handle(StudentProfile $student): array
    {
        // subjectsForGroup() returns both the "every student" rows (group_id null)
        // and this student's own group's rows in one collection - group_id is what
        // tells them apart, not subject_type (a group's own compulsory subjects,
        // e.g. Humanities' History/Civics/Geography, are still group-specific).
        $classGroupSubjects = $student->class?->subjectsForGroup($student->current_group_id)->load('subject.papers') ?? collect();

        $compulsorySubjects = $classGroupSubjects
            ->filter(fn ($classGroupSubject) => $classGroupSubject->group_id === null && $classGroupSubject->subject_type === SubjectType::Compulsory)
            ->flatMap(fn ($classGroupSubject): Collection => $this->namesWithPapers($classGroupSubject->subject))
            ->unique()
            ->sort()
            ->values();

        $groupCompulsorySubjects = $classGroupSubjects
            ->filter(fn ($classGroupSubject) => $classGroupSubject->group_id !== null && $classGroupSubject->subject_type === SubjectType::Compulsory)
            ->flatMap(fn ($classGroupSubject): Collection => $this->namesWithPapers($classGroupSubject->subject));

        $optionalSelections = $student->optionalSubjects()->with('subject.papers')->get();

        $mainOptionalSubjects = $optionalSelections
            ->where('role', OptionalSubjectRole::MainOptional)
            ->flatMap(fn ($selection): Collection => $this->namesWithPapers($selection->subject));

        return [
            [
                'heading' => 'Compulsory Subjects',
                'subjects' => $compulsorySubjects,
                'empty' => 'No compulsory subjects found.',
                'color' => 'info',
                'hideWhenEmpty' => false,
            ],
            [
                'heading' => 'Group Subject',
                'subjects' => $groupCompulsorySubjects->merge($mainOptionalSubjects)->unique()->sort()->values(),
                'color' => 'warning',
                'hideWhenEmpty' => true,
            ],
            [
                'heading' => 'Additional Subject',
                'subjects' => $optionalSelections
                    ->where('role', OptionalSubjectRole::ExtraOptional)
                    ->flatMap(fn ($selection): Collection => $this->namesWithPapers($selection->subject))
                    ->values(),
                'color' => 'success',
                'hideWhenEmpty' => true,
            ],
        ];
    }

    /**
     * A subject's papers by name (Biology 1st Paper, Biology 2nd Paper), or
     * the subject itself when it has none.
     *
     * @return Collection<int, string>
     */
    private function namesWithPapers(?Subject $subject): Collection
    {
        if (! $subject) {
            return collect();
        }

        if ($subject->papers->isEmpty()) {
            return collect([$subject->display_name]);
        }

        return $subject->papers
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->map(fn (Subject $paper): string => $paper->display_name)
            ->values();
    }
}
