<?php

namespace Database\Factories;

use App\Models\FeatureSearchMiss;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeatureSearchMiss>
 */
class FeatureSearchMissFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'panel' => 'admin',
            'query' => fake()->unique()->words(2, true),
            'times' => 1,
            'last_user_id' => null,
            'last_searched_at' => now(),
        ];
    }
}
