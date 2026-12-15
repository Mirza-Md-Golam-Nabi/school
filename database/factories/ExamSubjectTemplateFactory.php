<?php

namespace Database\Factories;

use App\Models\Classes;
use App\Models\ExamSubjectTemplate;
use App\Models\ExamType;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamSubjectTemplate>
 */
class ExamSubjectTemplateFactory extends Factory
{
    /**
     * A written-only subject of 100 marks, pass 33.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'class_id' => fn (): int => Classes::create(['name' => 'Class '.fake()->unique()->numberBetween(1, 9999), 'order' => 1, 'is_active' => true])->id,
            'exam_type_id' => fn (): int => ExamType::create(['name' => 'Exam '.fake()->unique()->numberBetween(1, 9999), 'is_active' => true])->id,
            'subject_id' => fn (): int => Subject::create(['name' => ucfirst(fake()->unique()->word()), 'has_written' => true, 'is_active' => true])->id,
            'subject_name' => null,
            'subject_name_bn' => null,
            'mcq_total' => null,
            'mcq_pass_mark' => null,
            'written_total' => 100,
            'written_pass_mark' => null,
            'practical_total' => null,
            'practical_pass_mark' => null,
            'total_marks' => 100,
            'pass_mark' => 33,
            'check_mcq_pass' => false,
            'check_written_pass' => false,
            'check_practical_pass' => false,
            'check_joint_pass' => false,
            'joint_pass_parts' => null,
            'joint_pass_mark' => null,
            'contributes_to_target' => true,
        ];
    }

    /**
     * Written 70 + MCQ 30, each passed on its own (23 / 10).
     */
    public function writtenAndMcq(): static
    {
        return $this->state(fn (): array => [
            'mcq_total' => 30,
            'mcq_pass_mark' => 10,
            'written_total' => 70,
            'written_pass_mark' => 23,
            'total_marks' => 100,
            'pass_mark' => 33,
            'check_mcq_pass' => true,
            'check_written_pass' => true,
        ]);
    }
}
