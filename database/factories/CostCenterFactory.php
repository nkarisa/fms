<?php

namespace Database\Factories;

use App\Models\CostCenter;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CostCenter>
 */
class CostCenterFactory extends Factory
{
    protected $model = CostCenter::class;

    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'code' => strtoupper($this->faker->unique()->bothify('CC-####')),
            'name' => $this->faker->words(2, true),
            'type' => CostCenter::TYPE_PERMANENT,
            'status' => CostCenter::STATUS_ACTIVE,
        ];
    }

    public function project(): static
    {
        return $this->state(fn () => ['type' => CostCenter::TYPE_PROJECT]);
    }
}
