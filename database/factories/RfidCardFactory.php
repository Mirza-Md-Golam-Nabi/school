<?php

namespace Database\Factories;

use App\Models\RfidCard;
use App\Models\TeacherProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<RfidCard>
 */
class RfidCardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'holder_type' => TeacherProfile::class,
            'holder_id' => TeacherProfile::factory(),
            'card_number' => (string) fake()->unique()->numberBetween(1000000, 9999999),
        ];
    }

    public function forPerson(Model $person): static
    {
        return $this->state(fn (): array => [
            'holder_type' => $person->getMorphClass(),
            'holder_id' => $person->getKey(),
        ]);
    }
}
