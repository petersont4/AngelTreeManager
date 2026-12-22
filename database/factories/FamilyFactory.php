<?php

namespace Database\Factories;

use App\Models\Family;
use App\Models\ProgramYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Family>
 */
class FamilyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'program_year_id' => ProgramYear::factory(),
            'guardian_name' => fake()->name(),
            'address' => fake()->address(),
            'phone' => fake()->numerify('555-01##'),
        ];
    }
}
