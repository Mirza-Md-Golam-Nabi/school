<?php

namespace Database\Factories;

use App\Models\AccountTransfer;
use App\Models\SchoolAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountTransfer>
 */
class AccountTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_account_id' => fn (): int => SchoolAccount::create(['name' => 'Cash', 'current_balance' => 100000])->id,
            'to_account_id' => fn (): int => SchoolAccount::create(['name' => 'Bank', 'current_balance' => 0])->id,
            'amount' => fake()->numberBetween(100, 5000),
            'transfer_date' => today()->toDateString(),
            'note' => null,
        ];
    }
}
