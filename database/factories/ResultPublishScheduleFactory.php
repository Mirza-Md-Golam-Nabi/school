<?php

namespace Database\Factories;

use App\Models\ExamType;
use App\Models\ResultPublishSchedule;
use App\Support\AcademicSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultPublishSchedule>
 */
class ResultPublishScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_type_id' => fn (): int => ExamType::create(['name' => fake()->unique()->words(2, true), 'is_active' => true])->id,
            'session_year' => AcademicSession::currentYearFor(),
            'publish_at' => now()->addDay()->startOfHour(),
        ];
    }

    public function due(): static
    {
        return $this->state(fn (): array => ['publish_at' => now()->subMinute()]);
    }
}
