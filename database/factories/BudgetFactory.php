<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Budget>
 */
class BudgetFactory extends Factory
{
    protected $model = Budget::class;

    public function definition(): array
    {
        return [
            'cost_center_id' => CostCenter::factory(),
            'fiscal_year_id' => FiscalYear::factory(),
            'amount' => '1000000.00',
        ];
    }
}
