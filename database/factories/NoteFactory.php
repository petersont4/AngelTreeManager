<?php

namespace Database\Factories;

use App\Enums\NoteType;
use App\Models\Child;
use App\Models\Family;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'family_id' => Family::factory(),
            'type' => NoteType::Registration,
            'body' => fake()->sentence(),
            'user_id' => User::factory(),
        ];
    }

    /** About a child, instead of a family. */
    public function forChild(Child $child): static
    {
        return $this->state(['family_id' => null, 'child_id' => $child->id]);
    }
}
