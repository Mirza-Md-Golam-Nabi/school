<?php

namespace App\Support;

use App\Models\ResultRule;
use App\Models\SchoolSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The school's one attendance step table and pass marks (Institute Settings),
 * used by every result rule whose attendance part ticks "use the common
 * steps" - written once instead of in every rule.
 *
 * The table is written for OUT_OF marks (e.g. 10). A rule whose attendance
 * part is worth another number of marks gets every step and the pass marks
 * in proportion (5 marks: 90% = 10 becomes 5), and the admin is warned.
 */
class CommonAttendanceSteps
{
    public const STEPS_SETTING = 'result_attendance_steps';

    public const OUT_OF_SETTING = 'result_attendance_steps_out_of';

    public const PASS_MARKS_SETTING = 'result_attendance_pass_marks';

    public const DEFAULT_OUT_OF = 10;

    public const DEFAULT_PASS_MARKS = 4;

    /**
     * @var list<array{min_percent: int, marks: int}>
     */
    public const DEFAULT_STEPS = [
        ['min_percent' => 90, 'marks' => 10],
        ['min_percent' => 80, 'marks' => 9],
        ['min_percent' => 70, 'marks' => 8],
        ['min_percent' => 60, 'marks' => 7],
        ['min_percent' => 50, 'marks' => 6],
        ['min_percent' => 45, 'marks' => 5],
        ['min_percent' => 40, 'marks' => 4],
    ];

    /**
     * The steps as written in Institute Settings, highest first.
     *
     * @return list<array{min_percent: float, marks: float}>
     */
    public static function steps(): array
    {
        $saved = json_decode((string) SchoolSetting::get(self::STEPS_SETTING, ''), true);

        return self::normalize(is_array($saved) && $saved !== [] ? $saved : self::DEFAULT_STEPS);
    }

    /**
     * How many marks the Institute Settings table is written for.
     */
    public static function outOf(): float
    {
        $outOf = (float) SchoolSetting::get(self::OUT_OF_SETTING, self::DEFAULT_OUT_OF);

        return $outOf > 0 ? $outOf : (float) self::DEFAULT_OUT_OF;
    }

    public static function passMarks(): float
    {
        return (float) SchoolSetting::get(self::PASS_MARKS_SETTING, self::DEFAULT_PASS_MARKS);
    }

    /**
     * The steps for an attendance part worth $partMarks: as written when it
     * matches the table, else every step's marks in proportion.
     *
     * @return list<array{min_percent: float, marks: float}>
     */
    public static function stepsFor(float $partMarks): array
    {
        return array_map(fn (array $step): array => [
            'min_percent' => $step['min_percent'],
            'marks' => self::scale($step['marks'], $partMarks),
        ], self::steps());
    }

    public static function passMarksFor(float $partMarks): float
    {
        return self::scale(self::passMarks(), $partMarks);
    }

    /**
     * Whether an attendance part worth $partMarks takes the table as written.
     */
    public static function fits(float $partMarks): bool
    {
        return abs($partMarks - self::outOf()) < 0.005;
    }

    /**
     * "90% = 10, 80% = 9, 70% = 8 (out of 10) - pass marks 4"
     */
    public static function summary(): string
    {
        $steps = collect(self::steps())
            ->map(fn (array $step): string => ($step['min_percent'] + 0).'% = '.($step['marks'] + 0))
            ->implode(', ');

        return __(':steps (out of :out_of) - pass marks :pass', [
            'steps' => $steps,
            'out_of' => self::outOf() + 0,
            'pass' => self::passMarks() + 0,
        ]);
    }

    /**
     * The warning for an attendance part that uses the common steps but is
     * worth other marks than the table, or null when it fits.
     */
    public static function mismatchWarning(float $partMarks): ?string
    {
        if ($partMarks <= 0 || self::fits($partMarks)) {
            return null;
        }

        $firstStep = self::steps()[0] ?? null;

        return __('The common attendance steps in Institute Settings are written for :out_of marks, but attendance here is :marks marks. Change the attendance share so it is :out_of marks. If you leave it, every step is scaled to :marks marks (e.g. :percent% present = :scaled instead of :written).', [
            'out_of' => self::outOf() + 0,
            'marks' => round($partMarks, 2) + 0,
            'percent' => ($firstStep['min_percent'] ?? 0) + 0,
            'scaled' => self::scale($firstStep['marks'] ?? 0, $partMarks) + 0,
            'written' => ($firstStep['marks'] ?? 0) + 0,
        ]);
    }

    /**
     * The rules whose attendance part uses the common steps but is worth
     * other marks than the table, with those marks.
     *
     * @return Collection<int, array{name: string, marks: float}>
     */
    public static function rulesNotFitting(): Collection
    {
        return ResultRule::query()
            ->whereHas('components', fn (Builder $components) => $components->where('use_common_attendance_steps', true))
            ->with('components')
            ->orderBy('name')
            ->get()
            ->map(fn (ResultRule $rule): ?array => ($marks = $rule->commonAttendancePartMarks()) !== null && ! self::fits($marks)
                ? ['name' => $rule->name, 'marks' => $marks]
                : null)
            ->filter()
            ->values();
    }

    /**
     * Form or saved rows as clean numbers, highest step first.
     *
     * @param  array<array-key, mixed>  $steps
     * @return list<array{min_percent: float, marks: float}>
     */
    public static function normalize(array $steps): array
    {
        return collect($steps)
            ->filter(fn (mixed $step): bool => is_array($step) && is_numeric($step['min_percent'] ?? null) && is_numeric($step['marks'] ?? null))
            ->map(fn (array $step): array => ['min_percent' => (float) $step['min_percent'], 'marks' => (float) $step['marks']])
            ->sortByDesc('min_percent')
            ->values()
            ->all();
    }

    private static function scale(float $marks, float $partMarks): float
    {
        return self::fits($partMarks) ? $marks : round($marks * $partMarks / self::outOf(), 2);
    }
}
