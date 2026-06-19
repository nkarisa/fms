<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Entity>
 */
class EntityFactory extends Factory
{
    protected $model = Entity::class;

    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'parent_id' => null,
            'type' => Entity::TYPE_LOCATION,
            'name' => $this->faker->city().' Branch',
            'code' => strtoupper($this->faker->unique()->bothify('LOC-####')),
            'country_id' => null,
            'transacting_currency_code' => null,
            'is_active' => true,
        ];
    }

    public function hq(): static
    {
        return $this->state(fn () => ['type' => Entity::TYPE_HQ, 'name' => 'Headquarters']);
    }

    public function childOf(Entity $parent): static
    {
        return $this->state(fn () => [
            'organisation_id' => $parent->organisation_id,
            'parent_id' => $parent->id,
        ]);
    }
}
