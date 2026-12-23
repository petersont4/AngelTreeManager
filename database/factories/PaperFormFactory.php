<?php

namespace Database\Factories;

use App\Models\PaperForm;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An appointment card that no household has yet. Use for($household) to give it to one.
 *
 * @extends Factory<PaperForm>
 */
class PaperFormFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Barcode::newCode('APMT'),
            'batch' => (string) Str::ulid(),
            'user_id' => User::factory(),
        ];
    }
}
