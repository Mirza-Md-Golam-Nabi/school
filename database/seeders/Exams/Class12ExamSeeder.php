<?php

namespace Database\Seeders\Exams;

/**
 * Class 12 (session = last year, as Students\Class12StudentSeeder):
 * Tutorial in September, Pre-test in October of the session's second year.
 * Pre-test result = Tutorial 15 + Pre-test 75 + Attendance 10, attendance
 * counted from January 1 of that year (no attendance is kept before it).
 */
class Class12ExamSeeder extends CollegeExamSeeder
{
    public const RULE_NAME = 'College Pre-test Result';

    protected function className(): string
    {
        return 'Class 12';
    }

    protected function sessionYear(): int
    {
        return now()->year - 1;
    }

    protected function termExamType(): string
    {
        return 'Pre-test';
    }

    protected function ruleName(): string
    {
        return self::RULE_NAME;
    }

    protected function startDates(): array
    {
        $year = $this->sessionYear() + 1;

        return [
            self::TUTORIAL => "{$year}-09-06",
            'Pre-test' => "{$year}-10-11",
        ];
    }

    protected function attendanceFrom(): ?string
    {
        return ($this->sessionYear() + 1).'-01-01';
    }
}
