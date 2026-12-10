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
     * কলেজ ক্লাসে পত্র থাকা বিষয় (Biology) তার পত্রের নামে দেখায় (Subject::displayNamesWithPapers())।
     * স্কুল ক্লাস (Class 9-10) একই মূল বিষয় ব্যবহার করে কিন্তু তার পত্র নয় - সেখানে শুধু মূল নাম।
     *
     * @return list<array{heading: string, subjects: Collection<int, string>, empty?: string, color: string, hideWhenEmpty: bool}>
     */
    public function handle(StudentProfile $student): array
    {
        $showsPapers = (bool) $student->class?->isCollege();

        $namesOf = fn (?Subject $subject): Collection => match (true) {
            $subject === null => collect(),
            $showsPapers => $subject->displayNamesWithPapers(),
            default => collect([$subject->display_name]),
        };

        // subjectsForGroup() returns both the "every student" rows (group_id null)
        // and this student's own group's rows in one collection - group_id is what
        // tells them apart, not subject_type (a group's own compulsory subjects,
        // e.g. Humanities' History/Civics/Geography, are still group-specific).
        $classGroupSubjects = $student->class?->subjectsForGroup($student->current_group_id)->load('subject.papers') ?? collect();

        $compulsorySubjects = $classGroupSubjects
            ->filter(fn ($classGroupSubject) => $classGroupSubject->group_id === null && $classGroupSubject->subject_type === SubjectType::Compulsory)
            ->flatMap(fn ($classGroupSubject): Collection => $namesOf($classGroupSubject->subject))
            ->unique()
            ->sort()
            ->values();

        $groupCompulsorySubjects = $classGroupSubjects
            ->filter(fn ($classGroupSubject) => $classGroupSubject->group_id !== null && $classGroupSubject->subject_type === SubjectType::Compulsory)
            ->flatMap(fn ($classGroupSubject): Collection => $namesOf($classGroupSubject->subject));

        $optionalSelections = $student->optionalSubjects()->with('subject.papers')->get();

        $mainOptionalSubjects = $optionalSelections
            ->where('role', OptionalSubjectRole::MainOptional)
            ->flatMap(fn ($selection): Collection => $namesOf($selection->subject));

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
                    ->flatMap(fn ($selection): Collection => $namesOf($selection->subject))
                    ->values(),
                'color' => 'success',
                'hideWhenEmpty' => true,
            ],
        ];
    }
}
