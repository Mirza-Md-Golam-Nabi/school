<?php

namespace Database\Factories;

use App\Enums\FeeWaiverSource;
use App\Models\FeeWaiver;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass the invoice: FeeWaiver::factory()->for($invoice, 'invoice')->create().
 *
 * @extends Factory<FeeWaiver>
 */
class FeeWaiverFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'amount' => fake()->numberBetween(50, 500),
            'source' => FeeWaiverSource::Invoice,
            'reason' => null,
            'given_at' => today()->toDateString(),
            'is_estimated' => false,
        ];
    }

    public function atCounter(): static
    {
        return $this->state(fn (): array => ['source' => FeeWaiverSource::Counter]);
    }
}
