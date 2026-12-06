<?php

namespace App\Console\Commands;

use App\Enums\ClassLevel;
use App\Enums\SubjectType;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Support\ClassGroupSubjectDefinitions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

use function Laravel\Prompts\text;

#[Signature('attach:subject
    {--primary : Attach the compulsory subjects for Class 1-5 (no groups)}
    {--class-6-8 : Attach the compulsory subjects for Class 6-8 (no groups)}
    {--secondary : Attach the Class 9-10 group-subject mapping (Science/Business Studies/Humanities)}
    {--college : Attach the Class 11-12 group-subject mapping and set each group main optional subject count}
    {--main-optional= : With --college, main optional subject count per group, e.g. "Humanities:3,Science:1" - other groups are asked for}'
)]
#[Description('Creates the Science/Business Studies/Humanities groups, links them to the relevant classes, and attaches each subject to its class+group using firstOrCreate - existing attachments are never recreated.')]
class AttachSubject extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('primary') && ! $this->option('class-6-8') && ! $this->option('secondary') && ! $this->option('college')) {
            $this->error('Please provide at least one option: --primary, --class-6-8, --secondary or --college');

            return self::FAILURE;
        }

        if (filled($this->option('main-optional')) && ! $this->option('college')) {
            $this->error('--main-optional can only be used with --college');

            return self::FAILURE;
        }

        $mainOptionalCounts = $this->mainOptionalCountsFromOption();

        if ($mainOptionalCounts === null) {
            return self::FAILURE;
        }

        $attached = 0;
        $skipped = 0;

        if ($this->option('primary')) {
            $result = $this->attachPrimary();

            if ($result === null) {
                return self::FAILURE;
            }

            [$a, $s] = $result;
            $attached += $a;
            $skipped += $s;
        }

        if ($this->option('class-6-8')) {
            $result = $this->attachClassSixToEight();

            if ($result === null) {
                return self::FAILURE;
            }

            [$a, $s] = $result;
            $attached += $a;
            $skipped += $s;
        }

        if ($this->option('secondary')) {
            $result = $this->attachSecondary();

            if ($result === null) {
                return self::FAILURE;
            }

            [$a, $s] = $result;
            $attached += $a;
            $skipped += $s;
        }

        if ($this->option('college')) {
            $result = $this->attachCollege($mainOptionalCounts);

            if ($result === null) {
                return self::FAILURE;
            }

            [$a, $s] = $result;
            $attached += $a;
            $skipped += $s;
        }

        $this->newLine();
        $this->info("Done - {$attached} attached, {$skipped} already existed.");

        return self::SUCCESS;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function attachPrimary(): ?array
    {
        $classes = $this->resolveClasses(ClassLevel::Primary, hasGroup: false, label: 'Class 1-5');

        if ($classes === null) {
            return null;
        }

        $this->info('Attaching Class 1-5 compulsory subjects...');

        return $this->attachMapping(ClassGroupSubjectDefinitions::primary(), $classes, collect());
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function attachClassSixToEight(): ?array
    {
        $classes = $this->resolveClasses(ClassLevel::Secondary, hasGroup: false, label: 'Class 6-8');

        if ($classes === null) {
            return null;
        }

        $this->info('Attaching Class 6-8 compulsory subjects...');

        return $this->attachMapping(ClassGroupSubjectDefinitions::classSixToEight(), $classes, collect());
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function attachSecondary(): ?array
    {
        $classes = $this->resolveClasses(ClassLevel::Secondary, hasGroup: true, label: 'Class 9-10');

        if ($classes === null) {
            return null;
        }

        $this->info('Attaching Class 9-10 group subjects...');

        $groups = $this->resolveGroups($classes);

        return $this->attachMapping(ClassGroupSubjectDefinitions::secondary(), $classes, $groups);
    }

    /**
     * Attaches the Class 11-12 mapping, then sets how many main optional
     * subjects a student of each group takes.
     *
     * @param  array<string, int>  $mainOptionalCounts
     * @return array{0: int, 1: int}|null
     */
    private function attachCollege(array $mainOptionalCounts): ?array
    {
        $classes = $this->resolveClasses(ClassLevel::College, hasGroup: true, label: 'Class 11-12');

        if ($classes === null) {
            return null;
        }

        $this->info('Attaching Class 11-12 group subjects...');

        $groups = $this->resolveGroups($classes);
        $result = $this->attachMapping(ClassGroupSubjectDefinitions::college(), $classes, $groups);

        $this->info('Setting Class 11-12 main optional subject counts...');

        foreach ($groups as $groupName => $group) {
            if (! $this->setMainOptionalCount($classes, $group, $mainOptionalCounts[$groupName] ?? null)) {
                return null;
            }
        }

        return $result;
    }

    /**
     * Sets the group's main optional subject count on every given class: the
     * --main-optional value if given, otherwise asked for. The question
     * defaults to the count already saved, so --no-interaction keeps it. The
     * count can be at most the group's "Main or 4th" + "Main only" subjects.
     */
    private function setMainOptionalCount(Collection $classes, Group $group, ?int $countFromOption): bool
    {
        $maximum = $classes
            ->map(fn (Classes $class): int => ClassGroupSubject::mainOptionalSubjectOptions($class->id, $group->id)->count())
            ->min();

        if ($countFromOption !== null && $countFromOption > $maximum) {
            $this->error("{$group->name} has only {$maximum} main optional subject(s) - --main-optional cannot set {$countFromOption}.");

            return false;
        }

        $savedCount = min(ClassGroup::mainOptionalCount($classes->first()->id, $group->id), $maximum);

        $count = $countFromOption ?? match ($this->input->isInteractive()) {
            true => (int) text(
                label: "How many main optional subjects does a {$group->name} student take?",
                default: (string) $savedCount,
                validate: fn (string $value): ?string => preg_match('/^\d+$/', trim($value)) === 1 && (int) $value <= $maximum
                    ? null
                    : "Enter a whole number from 0 to {$maximum}.",
                hint: "0 - {$maximum}",
            ),
            false => $savedCount,
        };

        ClassGroup::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('group_id', $group->id)
            ->get()
            ->each(fn (ClassGroup $classGroup): bool => $classGroup->update(['main_optional_count' => $count]));

        $this->line("  = {$group->name}: {$count} main optional subject(s)");

        return true;
    }

    /**
     * The --main-optional option as group name => count ("Humanities:3,
     * Science:1"), or null after reporting a malformed entry or unknown group.
     *
     * @return array<string, int>|null
     */
    private function mainOptionalCountsFromOption(): ?array
    {
        $counts = [];

        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('main-optional')))) as $entry) {
            if (preg_match('/^(.+?)\s*:\s*(\d+)$/', $entry, $matches) !== 1) {
                $this->error("Invalid --main-optional entry \"{$entry}\" - use Group:count, e.g. Humanities:3");

                return null;
            }

            if (! in_array($matches[1], ClassGroupSubjectDefinitions::SECONDARY_GROUPS, true)) {
                $this->error("Unknown group \"{$matches[1]}\" in --main-optional - use one of: ".implode(', ', ClassGroupSubjectDefinitions::SECONDARY_GROUPS));

                return null;
            }

            $counts[$matches[1]] = (int) $matches[2];
        }

        return $counts;
    }

    private function resolveClasses(ClassLevel $level, bool $hasGroup, string $label): ?Collection
    {
        $classes = Classes::query()
            ->where('level', $level)
            ->where('has_group', $hasGroup)
            ->get();

        if ($classes->isEmpty()) {
            $this->error("No {$label} classes found. Run `create:class` for that level first.");

            return null;
        }

        return $classes;
    }

    /**
     * @param  array<int, array{group: ?string, subject_type: SubjectType, subjects: array<int, string>}>  $mapping
     * @param  Collection<string, Group>  $groups
     * @return array{0: int, 1: int}
     */
    private function attachMapping(array $mapping, Collection $classes, Collection $groups): array
    {
        $attached = 0;
        $skipped = 0;

        foreach ($mapping as $entry) {
            $groupLabel = $entry['group'] ?? 'All Groups';
            $groupId = $entry['group'] === null ? null : $groups[$entry['group']]->id;

            foreach ($entry['subjects'] as $subjectName) {
                $subject = Subject::where('name', $subjectName)->first();

                if (! $subject) {
                    $this->warn("  ! Subject not found, skipping: {$subjectName}");

                    continue;
                }

                foreach ($classes as $class) {
                    $record = ClassGroupSubject::firstOrCreate(
                        [
                            'class_id' => $class->id,
                            'group_id' => $groupId,
                            'subject_id' => $subject->id,
                        ],
                        ['subject_type' => $entry['subject_type']]
                    );

                    if ($record->wasRecentlyCreated) {
                        $attached++;
                        $this->line("  + Attached: {$subjectName} → {$class->name} ({$groupLabel})");
                    } else {
                        $skipped++;
                    }
                }
            }
        }

        return [$attached, $skipped];
    }

    /**
     * Ensures the Science/Business Studies/Humanities groups exist (with their Bengali
     * names - an existing blank name_bn is filled, a set one is kept) and are
     * linked to the given classes, returning them keyed by name.
     *
     * @return Collection<string, Group>
     */
    private function resolveGroups(Collection $classes): Collection
    {
        return collect(ClassGroupSubjectDefinitions::SECONDARY_GROUPS)
            ->mapWithKeys(function (string $name) use ($classes) {
                $nameBn = ClassGroupSubjectDefinitions::SECONDARY_GROUP_NAMES_BN[$name];

                $group = Group::firstOrCreate(['name' => $name], ['name_bn' => $nameBn, 'is_active' => true]);

                if (blank($group->name_bn)) {
                    $group->update(['name_bn' => $nameBn]);
                }

                $group->classes()->syncWithoutDetaching($classes->pluck('id'));

                return [$name => $group];
            });
    }
}
