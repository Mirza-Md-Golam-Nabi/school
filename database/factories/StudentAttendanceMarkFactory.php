<?php

namespace Database\Factories;

use App\Models\StudentAttendanceMark;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Give exam_id and student_id (there are no exam / student factories); pass
 * a subject_id for one subject only, else the number counts in every subject.
 *
 * @extends Factory<StudentAttendanceMark>
 */
class StudentAttendanceMarkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => null,
            'marks' => fake()->numberBetween(0, 10),
        ];
    }
}
