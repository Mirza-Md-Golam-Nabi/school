<?php

namespace Database\Seeders;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ClassLevel;
use App\Enums\UserType;
use App\Models\Attendance;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\WorkingDaysCalculator;
use App\Support\AcademicSession;
use Database\Seeders\Helpers\AttendanceSeedHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class StudentAttendanceSeeder extends Seeder
{
    /**
     * School students (Class 1-10): the last months of attendance kept.
     */
    public const SCHOOL_MONTHS = 4;

    /**
     * School students: chance of being present on a working day.
     */
    public const SCHOOL_PRESENT_PERCENT = 90;

    /**
     * College students: the share of each class whose attendance stays at
     * or above COLLEGE_MIN_RATE - it gives the result's attendance part its
     * pass marks. The rest are below it.
     */
    public const COLLEGE_ABOVE_MIN_SHARE = 0.97;

    public const COLLEGE_MIN_RATE = 0.40;

    private WorkingDaysCalculator $calculator;

    private ?int $markedBy;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $students = StudentProfile::active()->with('class')->get();

        if ($students->isEmpty()) {
            return;
        }

        AttendanceSeedHelper::ensureWeekendDaysConfigured();

        $this->calculator = new WorkingDaysCalculator;
        $this->markedBy = User::where('user_type', UserType::Admin)->value('id')
            ?? User::query()->value('id');

        [$collegeStudents, $schoolStudents] = $students->partition(
            fn (StudentProfile $student): bool => $student->class?->level === ClassLevel::College
        );

        $this->seedSchoolAttendance($schoolStudents);
        $this->seedCollegeAttendance($collegeStudents);
    }

    /**
     * Every school student, every working day of the last SCHOOL_MONTHS
     * months, present SCHOOL_PRESENT_PERCENT% of the time.
     *
     * @param  Collection<int, StudentProfile>  $students
     */
    private function seedSchoolAttendance(Collection $students): void
    {
        if ($students->isEmpty()) {
            return;
        }

        [$from, $to] = AttendanceSeedHelper::dateRange(self::SCHOOL_MONTHS);
        $workingDays = $this->calculator->getWorkingDays($from, $to);
        $existingKeys = $this->existingKeys($students, $from, $to);
        $rows = [];

        foreach ($workingDays as $date) {
            foreach ($students as $student) {
                if (isset($existingKeys[$student->id.'|'.$date->toDateString()])) {
                    continue;
                }

                $isPresent = fake()->boolean(self::SCHOOL_PRESENT_PERCENT);

                $rows[] = $this->attendanceRow($student, $date, $isPresent);
            }
        }

        $this->insertRows($rows);
    }

    /**
     * College students (Class 11-12), from January 1 of this year - or
     * their session's first day (July for Class 11), if later - up to
     * yesterday. Each student keeps one attendance rate across the whole
     * range, so any exam's counted dates see about the same rate: in each
     * class COLLEGE_ABOVE_MIN_SHARE of students stay at or above
     * COLLEGE_MIN_RATE (most of them 70-95%), the rest fall below it.
     *
     * @param  Collection<int, StudentProfile>  $students
     */
    private function seedCollegeAttendance(Collection $students): void
    {
        $to = Carbon::yesterday();

        foreach ($students->groupBy('current_class_id') as $classStudents) {
            $rates = self::collegeRates($classStudents->count());
            $rows = [];

            foreach ($classStudents->shuffle()->values() as $index => $student) {
                $sessionStart = Carbon::parse(AcademicSession::periodFor((int) $student->session_year, $student->class)['start']);
                $from = $sessionStart->max(Carbon::today()->startOfYear());

                if ($from->gt($to)) {
                    continue;
                }

                $workingDays = $this->calculator->getWorkingDays($from, $to)->values();
                $existingKeys = $this->existingKeys(new Collection([$student]), $from, $to);
                $rate = $rates[$index];
                // Present on spread-out days (not in one block), starting at a random point.
                $phase = fake()->randomFloat(4, 0, 1);

                foreach ($workingDays as $dayIndex => $date) {
                    if (isset($existingKeys[$student->id.'|'.$date->toDateString()])) {
                        continue;
                    }

                    $isPresent = floor(($dayIndex + 1) * $rate + $phase) > floor($dayIndex * $rate + $phase);

                    $rows[] = $this->attendanceRow($student, $date, $isPresent);
                }
            }

            $this->insertRows($rows);
        }
    }

    /**
     * One attendance rate (0-1) per student of a college class of
     * $studentCount: the first few below COLLEGE_MIN_RATE, then mostly
     * 70-95%, some 45-70%.
     *
     * @return list<float>
     */
    public static function collegeRates(int $studentCount): array
    {
        $belowCount = $studentCount - (int) ceil($studentCount * self::COLLEGE_ABOVE_MIN_SHARE);
        $rates = [];

        for ($index = 0; $index < $studentCount; $index++) {
            $rates[] = match (true) {
                $index < $belowCount => fake()->randomFloat(2, 0.15, 0.35),
                fake()->boolean(80) => fake()->randomFloat(2, 0.70, 0.95),
                default => fake()->randomFloat(2, 0.45, 0.70),
            };
        }

        return $rates;
    }

    /**
     * "student_id|date" of the attendance the students already have in the range.
     *
     * @param  Collection<int, StudentProfile>  $students
     * @return array<string, int>
     */
    private function existingKeys(Collection $students, Carbon $from, Carbon $to): array
    {
        return Attendance::query()
            ->where('attendable_type', StudentProfile::class)
            ->whereIn('attendable_id', $students->modelKeys())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get(['attendable_id', 'date'])
            ->map(fn (Attendance $attendance): string => $attendance->attendable_id.'|'.$attendance->date->toDateString())
            ->flip()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceRow(StudentProfile $student, Carbon $date, bool $isPresent): array
    {
        return [
            'attendable_type' => StudentProfile::class,
            'attendable_id' => $student->id,
            'date' => $date->toDateString(),
            'status' => ($isPresent ? AttendanceStatus::Present : AttendanceStatus::Absent)->value,
            'source' => AttendanceSource::Manual->value,
            'class_id' => $student->current_class_id,
            'marked_by' => $this->markedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertRows(array $rows): void
    {
        collect($rows)->chunk(1000)->each(fn ($chunk) => Attendance::insert($chunk->all()));
    }
}
