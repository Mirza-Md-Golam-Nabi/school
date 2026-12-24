<?php

namespace Database\Factories;

use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoutinePeriod>
 */
class RoutinePeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'routine_set_id' => RoutineSet::factory(),
            'sort_order' => 1,
            'name' => '1st Period',
            'start_time' => '10:00',
            'end_time' => '10:40',
            'is_break' => false,
        ];
    }
}
