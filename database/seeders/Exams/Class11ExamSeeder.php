<?php

namespace Database\Seeders\Exams;

use App\Enums\ClassLevel;
use App\Support\AcademicSession;

/**
 * Class 11 (session = the college session running today, as
 * Students\Class11StudentSeeder):
 * Tutorial in October, Half Yearly in November. Half Yearly result =
 * Tutorial 15 + Half Yearly 75 + Attendance 10, attendance counted from
 * the session's first day (July).
 */
class Class11ExamSeeder extends CollegeExamSeeder
{
    public const RULE_NAME = 'College Half Yearly Result';

    protected function className(): string
    {
        return 'Class 11';
    }

    protected function sessionYear(): int
    {
        return AcademicSession::currentYearFor(ClassLevel::College);
    }

    protected function termExamType(): string
    {
        return 'Half Yearly';
    }

    protected function ruleName(): string
    {
        return self::RULE_NAME;
    }

    protected function startDates(): array
    {
        $year = $this->sessionYear();

        return [
            self::TUTORIAL => "{$year}-10-04",
            'Half Yearly' => "{$year}-11-08",
        ];
    }
}
