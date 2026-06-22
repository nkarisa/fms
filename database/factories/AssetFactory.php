<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    protected $model = Asset::class;

    public function definition(): array
    {
        $entity = Entity::factory();

        return [
            'entity_id' => $entity,
            'code' => strtoupper($this->faker->unique()->bothify('AST-####')),
            'name' => $this->faker->words(2, true),
            'category' => 'Equipment',
            'asset_account_id' => Account::factory()->type(Account::TYPE_ASSET),
            'depreciation_expense_account_id' => Account::factory()->type(Account::TYPE_EXPENSE),
            'accumulated_depreciation_account_id' => Account::factory()->type(Account::TYPE_ASSET),
            'acquisition_date' => '2026-01-01',
            'cost' => '1200000.00',
            'residual_value' => '0.00',
            'accumulated_depreciation' => '0.00',
            'depreciation_method' => Asset::METHOD_STRAIGHT_LINE,
            'useful_life_months' => 60,
            'status' => Asset::STATUS_ACTIVE,
        ];
    }

    public function reducingBalance(string $annualRate): static
    {
        return $this->state(fn () => [
            'depreciation_method' => Asset::METHOD_REDUCING_BALANCE,
            'useful_life_months' => null,
            'reducing_balance_rate' => $annualRate,
        ]);
    }
}
