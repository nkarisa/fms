<?php

namespace Database\Factories;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountingPeriod>
 */
class AccountingPeriodFactory extends Factory
{
    protected $model = AccountingPeriod::class;

    public function definition(): array
    {
        return [
            'fiscal_year_id' => FiscalYear::factory(),
            'name' => '2026-06',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'status' => AccountingPeriod::STATUS_OPEN,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => AccountingPeriod::STATUS_CLOSED]);
    }
}
