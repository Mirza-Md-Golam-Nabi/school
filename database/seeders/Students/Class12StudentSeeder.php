<?php

namespace Database\Seeders\Students;

/**
 * Class 12 students from the college CSVs - session is last year, so rolls
 * start with its last two digits (2025 → 25xxxx).
 */
class Class12StudentSeeder extends CollegeStudentSeeder
{
    protected function className(): string
    {
        return 'Class 12';
    }

    protected function sessionYear(): int
    {
        return now()->year - 1;
    }
}
