<?php

namespace Database\Seeders\Students;

use App\Enums\ClassLevel;
use App\Support\AcademicSession;

/**
 * Class 11 students from the same college CSVs as Class 12 - session is the
 * college session running today, so rolls start with its last two digits
 * (2026 → 26xxxx).
 */
class Class11StudentSeeder extends CollegeStudentSeeder
{
    protected function className(): string
    {
        return 'Class 11';
    }

    protected function sessionYear(): int
    {
        return AcademicSession::currentYearFor(ClassLevel::College);
    }
}
