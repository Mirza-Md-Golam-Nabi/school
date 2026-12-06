<?php

namespace Database\Seeders\Students;

/**
 * Class 11 students from the same college CSVs as Class 12 - session is the
 * current year, so rolls start with its last two digits (2026 → 26xxxx).
 */
class Class11StudentSeeder extends CollegeStudentSeeder
{
    protected function className(): string
    {
        return 'Class 11';
    }

    protected function sessionYear(): int
    {
        return now()->year;
    }
}
