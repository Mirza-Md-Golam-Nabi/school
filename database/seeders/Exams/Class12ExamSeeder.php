<?php

namespace Database\Seeders\Exams;

use App\Enums\ClassLevel;
use App\Support\AcademicSession;

/**
 * Class 12 (session = the college session running today, as
 * Students\Class12StudentSeeder): Tutorial in September, Pre-test in
 * October. Pre-test result = Tutorial 15 + Pre-test 75 + Attendance 10,
 * attendance counted from the session's first day (July).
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
        return AcademicSession::currentYearFor(ClassLevel::College);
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
        $year = $this->sessionYear();

        return [
            self::TUTORIAL => "{$year}-09-06",
            'Pre-test' => "{$year}-10-11",
        ];
    }
}
