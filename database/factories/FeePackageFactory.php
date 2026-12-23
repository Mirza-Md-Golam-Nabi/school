<?php

namespace Database\Factories;

use App\Models\FeePackage;
use App\Models\FeeType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeePackage>
 */
class FeePackageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' Package',
            'is_active' => true,
        ];
    }

    /**
     * The package's fees, in the given order (first = paid first).
     *
     * @param  array<int, FeeType|int>  $feeTypes
     */
    public function withFeeTypes(array $feeTypes): static
    {
        return $this->afterCreating(function (FeePackage $package) use ($feeTypes): void {
            foreach (array_values($feeTypes) as $index => $feeType) {
                $package->items()->create([
                    'fee_type_id' => is_int($feeType) ? $feeType : $feeType->id,
                    'sort_order' => $index + 1,
                ]);
            }
        });
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
