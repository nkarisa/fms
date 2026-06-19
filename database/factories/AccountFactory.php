<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    public function definition(): array
    {
        $type = Account::TYPE_EXPENSE;

        return [
            'organisation_id' => Organisation::factory(),
            'parent_id' => null,
            'code' => (string) $this->faker->unique()->numberBetween(1000, 9999),
            'name' => $this->faker->words(2, true),
            'type' => $type,
            'normal_balance' => Account::normalBalanceFor($type),
            'is_postable' => true,
            'is_active' => true,
        ];
    }

    public function type(string $type): static
    {
        return $this->state(fn () => [
            'type' => $type,
            'normal_balance' => Account::normalBalanceFor($type),
        ]);
    }
}
