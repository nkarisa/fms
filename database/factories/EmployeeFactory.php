<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'code' => strtoupper($this->faker->unique()->bothify('EMP-####')),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'gross_salary' => '1000000.00',
            'hire_date' => '2026-01-01',
            'status' => Employee::STATUS_ACTIVE,
        ];
    }
}
