<?php

namespace Database\Factories;

use App\Models\StreetAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StreetAddress>
 */
class StreetAddressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('%###'),
            'street' => fake()->streetName(),
            'city' => fake()->city(),
            'state' => fake()->stateAbbr(),
            'zip' => fake()->numerify('#####'),
            'words' => fn (array $attributes) => StreetAddress::wordsFor($attributes['street'], $attributes['city'], $attributes['state'], $attributes['zip']),
        ];
    }
}
