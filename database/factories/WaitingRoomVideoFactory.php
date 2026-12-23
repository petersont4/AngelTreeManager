<?php

namespace Database\Factories;

use App\Models\WaitingRoomVideo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitingRoomVideo>
 */
class WaitingRoomVideoFactory extends Factory
{
    /**
     * Define the model's default state. There is no file behind it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'path' => 'waiting-room-videos/'.fake()->unique()->uuid().'.mp4',
            'size' => fake()->numberBetween(10_000_000, 900_000_000),
        ];
    }
}
