<?php

namespace App\Actions\Attendance;

use App\Enums\CardListFilter;
use App\Enums\CardListOrder;
use App\Models\AttendanceDevice;
use App\Models\Classes;
use App\Models\Group;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The active people whose card numbers are filled in or checked, grouped the way
 * the Excel file (a sheet each) and the PDF (a page each) show them: every class
 * section by section or group by group, then teachers and staff by name. Given a
 * device, only the people linked to it.
 */
class BuildCardRosterAction
{
    public const EVERYONE = 'all';

    public const TEACHERS = 'teacher';

    public const STAFF = 'staff';

    private const CLASS_PREFIX = 'class-';

    /**
     * @return array<string, string>
     */
    public static function audienceOptions(): array
    {
        return [
            self::EVERYONE => 'Everyone',
            self::TEACHERS => 'All Teachers',
            self::STAFF => 'All Staff',
            ...Classes::dropdownOptions()->mapWithKeys(fn (string $name, int $id): array => [self::CLASS_PREFIX.$id => $name])->all(),
        ];
    }

    /**
     * Whether any class is among the chosen audiences.
     *
     * @param  array<int, string>  $audiences
     */
    public static function includesStudents(array $audiences): bool
    {
        return array_diff($audiences, [self::TEACHERS, self::STAFF]) !== [];
    }

    /**
     * @param  array<int, string>  $audiences  Keys of audienceOptions().
     * @return array<int, array{title: string, is_student: bool, people: Collection<int, Model>}>
     */
    public function handle(array $audiences, CardListFilter $filter, CardListOrder $order = CardListOrder::SectionWise, ?AttendanceDevice $device = null): array
    {
        return collect($this->groups($audiences, $filter, $device))
            ->map(fn (array $group): array => [
                'title' => $group['title'],
                'is_student' => $group['is_student'],
                'people' => $group['is_student'] ? $this->arrange($group['query']->get(), $order) : $group['query']->get(),
            ])
            ->filter(fn (array $group): bool => $group['people']->isNotEmpty())
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $audiences
     */
    public function count(array $audiences, CardListFilter $filter, ?AttendanceDevice $device = null): int
    {
        return (int) collect($this->groups($audiences, $filter, $device))->sum(fn (array $group): int => $group['query']->count());
    }

    /**
     * Section by section in roll order - inside each group first, when arranged by
     * group. Students without a group or section come last.
     *
     * @param  Collection<int, StudentProfile>  $students
     * @return Collection<int, StudentProfile>
     */
    private function arrange(Collection $students, CardListOrder $order): Collection
    {
        $groupPositions = $order === CardListOrder::GroupWise ? Group::query()->inSecondaryGroupOrder()->pluck('id')->flip() : collect();
        $groupPosition = fn (StudentProfile $student): int => $groupPositions->get($student->current_group_id, PHP_INT_MAX);

        return $students->sortBy([
            fn (StudentProfile $a, StudentProfile $b): int => $groupPosition($a) <=> $groupPosition($b),
            fn (StudentProfile $a, StudentProfile $b): int => ($a->section === null) <=> ($b->section === null),
            fn (StudentProfile $a, StudentProfile $b): int => strnatcasecmp($a->section?->name ?? '', $b->section?->name ?? ''),
            fn (StudentProfile $a, StudentProfile $b): int => $a->roll_no <=> $b->roll_no,
            fn (StudentProfile $a, StudentProfile $b): int => $a->id <=> $b->id,
        ])->values();
    }

    /**
     * @param  array<int, string>  $audiences
     * @return array<int, array{title: string, is_student: bool, query: Builder<Model>}>
     */
    private function groups(array $audiences, CardListFilter $filter, ?AttendanceDevice $device): array
    {
        $enrollmentsShown = fn ($enrollments) => $enrollments->active()->when($device, fn ($query) => $query->where('attendance_device_id', $device->id));

        $isChosen = fn (string $audience): bool => in_array(self::EVERYONE, $audiences, true) || in_array($audience, $audiences, true);

        $groups = Classes::dropdownOptions()
            ->filter(fn (string $name, int $id): bool => $isChosen(self::CLASS_PREFIX.$id))
            ->map(fn (string $name, int $id): array => [
                'title' => $name,
                'is_student' => true,
                'query' => StudentProfile::query()
                    ->with(['section', 'group'])
                    ->where('current_class_id', $id),
            ])
            ->values();

        if ($isChosen(self::TEACHERS)) {
            $groups->push(['title' => 'Teachers', 'is_student' => false, 'query' => TeacherProfile::query()->orderedByUserName()]);
        }

        if ($isChosen(self::STAFF)) {
            $groups->push(['title' => 'Staff', 'is_student' => false, 'query' => StaffProfile::query()->orderedByUserName()]);
        }

        return $groups
            ->each(fn (array $group) => $group['query']
                ->active()
                ->with(['user', 'rfidCard', 'deviceEnrollments' => fn ($enrollments) => $enrollmentsShown($enrollments)->orderBy('attendance_device_id')])
                ->when($device, fn (Builder $query) => $query->whereHas('deviceEnrollments', $enrollmentsShown))
                ->when($filter !== CardListFilter::Everyone, fn (Builder $query) => $query->whereHas(
                    'rfidCard',
                    fn (Builder $card) => $card->whereNotNull('card_number'),
                    $filter === CardListFilter::WithCard ? '>=' : '<',
                )))
            ->all();
    }
}
