<?php

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\StudentProfile;
use Database\Seeders\ClassSeeder;
use Database\Seeders\ClassSubjectSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StudentAttendanceSeeder;
use Database\Seeders\Students\Class11StudentSeeder;
use Database\Seeders\Students\Class12StudentSeeder;
use Database\Seeders\StudentSeeder;
use Database\Seeders\SubjectSeeder;
use Database\Seeders\TeacherSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06'));

    foreach ([
        RoleSeeder::class, UserSeeder::class, TeacherSeeder::class, ClassSeeder::class, SubjectSeeder::class,
        ClassSubjectSeeder::class, Class12StudentSeeder::class, Class11StudentSeeder::class, StudentSeeder::class,
    ] as $seeder) {
        $this->seed($seeder);
    }

    $this->seed(StudentAttendanceSeeder::class);
});

/**
 * @return array{0: string, 1: string} first and last attendance date of the class
 */
function attendanceDatesOf(string $className): array
{
    $dates = Attendance::where('class_id', Classes::where('name', $className)->value('id'))->pluck('date');

    return [$dates->min()->toDateString(), $dates->max()->toDateString()];
}

it('keeps the last 4 months for school classes, about 90% present', function () {
    $class = Classes::where('name', 'Class 5')->sole();
    $attendance = Attendance::where('class_id', $class->id)->get();

    expect(attendanceDatesOf('Class 5'))->toBe(['2026-08-06', '2026-12-03'])
        ->and($attendance->where('status', AttendanceStatus::Present)->count() / $attendance->count())->toBeGreaterThan(0.85);
});

it('keeps class 11 and class 12 from their running july session start, up to yesterday', function () {
    // Both classes are in the 2026-27 college session, which starts on July 1.
    foreach (['Class 11', 'Class 12'] as $className) {
        [$first, $last] = attendanceDatesOf($className);

        expect(Carbon::parse($first)->isBefore('2026-07-06'))->toBeTrue()
            ->and(Carbon::parse($first)->gte('2026-07-01'))->toBeTrue()
            ->and($last)->toBe('2026-12-03');
    }
});

it('never marks attendance on friday or saturday', function () {
    expect(Attendance::pluck('date')->contains(fn (Carbon $date): bool => in_array($date->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true)))->toBeFalse();
});

it('keeps at least 97% of each college class at 40% attendance or more, the rest below', function (string $className) {
    $students = StudentProfile::where('current_class_id', Classes::where('name', $className)->value('id'))->get();

    $rates = $students->map(function (StudentProfile $student): float {
        $attendance = Attendance::where('attendable_type', StudentProfile::class)->where('attendable_id', $student->id)->get();

        return $attendance->where('status', AttendanceStatus::Present)->count() / $attendance->count();
    });

    $aboveCount = $rates->filter(fn (float $rate): bool => $rate >= StudentAttendanceSeeder::COLLEGE_MIN_RATE)->count();

    expect($aboveCount)->toBe((int) ceil($students->count() * StudentAttendanceSeeder::COLLEGE_ABOVE_MIN_SHARE))
        ->and($aboveCount)->toBeLessThan($students->count());
})->with(['Class 11', 'Class 12']);

it('does not add attendance again on a second run', function () {
    $countBefore = Attendance::count();

    $this->seed(StudentAttendanceSeeder::class);

    expect(Attendance::count())->toBe($countBefore);
});
