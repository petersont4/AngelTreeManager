<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\HouseholdMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HouseholdMember>
 */
class HouseholdMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birthday' => fake()->dateTimeBetween('-80 years', '-18 years')->format('Y-m-d'),
            'relationship' => fake()->randomElement(['Aunt', 'Grandparent', 'Partner', 'Uncle']),
            'phone' => fake()->numerify('(555)555-01##'),
            'email' => fake()->safeEmail(),
        ];
    }
}
