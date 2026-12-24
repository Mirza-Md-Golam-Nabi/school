<?php

namespace Database\Factories;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoutineEntry>
 */
class RoutineEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'routine_period_id' => RoutinePeriod::factory(),
            'routine_set_id' => fn (array $attributes): int => RoutinePeriod::find($attributes['routine_period_id'])->routine_set_id,
            'day' => WeekDay::Saturday,
        ];
    }
}
