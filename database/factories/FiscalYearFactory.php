<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FiscalYear>
 */
class FiscalYearFactory extends Factory
{
    protected $model = FiscalYear::class;

    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'name' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => FiscalYear::STATUS_OPEN,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => FiscalYear::STATUS_CLOSED]);
    }
}
