<?php

namespace Database\Factories;

use App\Models\Child;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wish>
 */
class WishFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'child_id' => Child::factory(),
            // A child has one wish per position. For all of them at once, use Child::factory()->withWishes().
            'position' => 1,
            'description' => fake()->randomElement([
                'Art set', 'Baby doll', 'Basketball', 'Board game', 'Building blocks', 'Coloring books',
                'Craft kit', 'Dinosaur toys', 'Doll house', 'Football', 'Headphones', 'Jump rope',
                'Kick scooter', 'Kitchen play set', 'Magic kit', 'Nail polish set', 'Picture books', 'Play dough',
                'Puzzle', 'Race car track', 'Red bicycle', 'Remote control car', 'Science kit', 'Skateboard',
                'Soccer ball', 'Stuffed animal', 'Toy trucks', 'Train set', 'Walkie talkies', 'Warm blanket',
            ]),
        ];
    }
}
