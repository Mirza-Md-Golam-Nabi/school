<?php

namespace Database\Seeders;

use App\Enums\ClassLevel;
use App\Enums\SubjectType;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Support\ClassGroupSubjectDefinitions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class ClassSubjectSeeder extends Seeder
{
    /**
     * Demo main optional subject counts for Class 11-12 (`attach:subject
     * --college` asks for these instead).
     *
     * @var array<string, int>
     */
    public const COLLEGE_MAIN_OPTIONAL_COUNTS = [
        'Science' => 1,
        'Business Studies' => 1,
        'Humanities' => 3,
    ];

    public function run(): void
    {
        $this->attachMapping(
            ClassGroupSubjectDefinitions::primary(),
            Classes::where('level', ClassLevel::Primary)->get(),
            collect()
        );

        $this->attachMapping(
            ClassGroupSubjectDefinitions::classSixToEight(),
            Classes::where('level', ClassLevel::Secondary)->where('has_group', false)->get(),
            collect()
        );

        $groupedClasses = Classes::where('level', ClassLevel::Secondary)->where('has_group', true)->get();

        $this->attachMapping(
            ClassGroupSubjectDefinitions::secondary(),
            $groupedClasses,
            $this->resolveGroups()
        );

        $collegeClasses = Classes::where('level', ClassLevel::College)->where('has_group', true)->get();

        $this->attachMapping(
            ClassGroupSubjectDefinitions::college(),
            $collegeClasses,
            $this->resolveGroups()
        );

        $this->setMainOptionalCounts($collegeClasses, self::COLLEGE_MAIN_OPTIONAL_COUNTS);
    }

    /**
     * Sets each group's main optional subject count on the given classes,
     * capped at the group's "Main or 4th" + "Main only" subjects.
     *
     * @param  Collection<int, Classes>  $classes
     * @param  array<string, int>  $countsByGroupName
     */
    private function setMainOptionalCounts(Collection $classes, array $countsByGroupName): void
    {
        $groups = $this->resolveGroups();

        foreach ($classes as $class) {
            foreach ($countsByGroupName as $groupName => $count) {
                $group = $groups->get($groupName);

                if (! $group) {
                    continue;
                }

                $maximum = ClassGroupSubject::mainOptionalSubjectOptions($class->id, $group->id)->count();

                ClassGroup::query()
                    ->where('class_id', $class->id)
                    ->where('group_id', $group->id)
                    ->get()
                    ->each(fn (ClassGroup $classGroup): bool => $classGroup->update(['main_optional_count' => min($count, $maximum)]));
            }
        }
    }

    /**
     * Attach every subject in the given group-subject mapping — as
     * compulsory or optional, for the given group (or every group when
     * `group` is null) — to each of the given classes.
     *
     * @param  array<int, array{group: ?string, subject_type: SubjectType, subjects: array<int, string>}>  $mapping
     * @param  Collection<int, Classes>  $classes
     * @param  Collection<string, Group>  $groups
     */
    private function attachMapping(array $mapping, Collection $classes, Collection $groups): void
    {
        if ($classes->isEmpty()) {
            return;
        }

        foreach ($mapping as $entry) {
            $groupId = $entry['group'] === null ? null : $groups[$entry['group']]->id;
            $subjects = Subject::whereIn('name', $entry['subjects'])->get();

            foreach ($subjects as $subject) {
                foreach ($classes as $class) {
                    ClassGroupSubject::firstOrCreate(
                        [
                            'class_id' => $class->id,
                            'group_id' => $groupId,
                            'subject_id' => $subject->id,
                        ],
                        ['subject_type' => $entry['subject_type']]
                    );
                }
            }
        }
    }

    /**
     * @return Collection<string, Group>
     */
    private function resolveGroups(): Collection
    {
        return Group::whereIn('name', ClassGroupSubjectDefinitions::SECONDARY_GROUPS)->get()->keyBy('name');
    }
}
