<?php

namespace Database\Factories;

use App\Enums\FaqAudience;
use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'central_id' => fake()->unique()->numberBetween(1, 1_000_000),
            'category' => fake()->randomElement(['Marks', 'Attendance', 'Leave']),
            'question' => rtrim(fake()->sentence(), '.').'?',
            'answer' => fake()->paragraph(),
            'audience' => FaqAudience::Teacher,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }

    public function forAdmins(): static
    {
        return $this->state(fn (): array => ['audience' => FaqAudience::Admin]);
    }
}
