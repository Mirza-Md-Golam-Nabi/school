<?php

namespace Database\Seeders\Students;

use App\Enums\ClassLevel;
use App\Support\AcademicSession;

/**
 * Class 12 students from the college CSVs - promoted from Class 11, so
 * their session is the college session running today (as for Class 11) and
 * the student list shows them, but they keep the roll they were admitted
 * with a year earlier (session 2026 → 25xxxx).
 */
class Class12StudentSeeder extends CollegeStudentSeeder
{
    protected function className(): string
    {
        return 'Class 12';
    }

    protected function sessionYear(): int
    {
        return AcademicSession::currentYearFor(ClassLevel::College);
    }

    protected function rollYear(): int
    {
        return $this->sessionYear() - 1;
    }
}
