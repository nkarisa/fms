<?php

namespace Database\Factories;

use App\Models\Currency;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    protected $model = Organisation::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company().' Church',
            'base_currency_code' => Currency::firstOrCreate(
                ['code' => 'USD'],
                ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2],
            )->code,
            'is_active' => true,
        ];
    }
}
