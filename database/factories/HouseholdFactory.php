<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\ProgramYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Household>
 */
class HouseholdFactory extends Factory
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
            'address' => fake()->unique()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->stateAbbr(),
            'zip' => fake()->postcode(),
            'phone' => fake()->numerify('(555)555-01##'),
        ];
    }

    /** Everything answered and the next open pickup time given, if the year has pickup days. */
    public function finished(): static
    {
        return $this
            ->state(fn () => [
                'guardian_relationship' => fake()->randomElement(['Mother', 'Father', 'Grandparent', 'Aunt', 'Foster parent']),
                'guardian_birthday' => fake()->dateTimeBetween('-60 years', '-20 years')->format('Y-m-d'),
                'email' => fake()->safeEmail(),
                'id_checked' => true,
                'completed_at' => now(),
            ])
            ->afterCreating(fn (Household $household) => $household->assignPickupTime());
    }
}
