<?php

namespace Database\Factories;

use App\Models\StudentSubjectExemption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Give student_id, class_id and subject_id (there are no student / class /
 * subject factories); exam_id stays null - every exam of the session -
 * unless forExam() names one.
 *
 * @extends Factory<StudentSubjectExemption>
 */
class StudentSubjectExemptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_year' => now()->year,
            'exam_id' => null,
            'reason' => fake()->optional()->sentence(4),
        ];
    }

    public function forExam(int $examId): static
    {
        return $this->state(fn (): array => ['exam_id' => $examId]);
    }
}
