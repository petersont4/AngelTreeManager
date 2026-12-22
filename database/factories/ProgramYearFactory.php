<?php

namespace Database\Factories;

use App\Models\ProgramYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgramYear>
 */
class ProgramYearFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => fake()->unique()->numberBetween(2020, 2099),
            'registration_opens_on' => fn (array $attributes) => "{$attributes['year']}-11-01",
            'registration_closes_on' => fn (array $attributes) => "{$attributes['year']}-11-20",
            'return_deadline' => fn (array $attributes) => "{$attributes['year']}-12-10",
        ];
    }
}
