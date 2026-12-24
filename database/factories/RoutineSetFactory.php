<?php

namespace Database\Factories;

use App\Models\RoutineSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoutineSet>
 */
class RoutineSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Routine '.fake()->unique()->numberBetween(1, 9999),
            'session_year' => (int) now()->year,
            'working_days' => ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
            'max_teacher_periods_per_day' => 6,
            'is_active' => true,
        ];
    }
}
