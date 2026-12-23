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
            'guardian_first_name' => fake()->firstName(),
            'guardian_last_name' => fake()->lastName(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->stateAbbr(),
            'zip' => fake()->postcode(),
            'phone' => fake()->numerify('(555)555-01##'),
        ];
    }
}
