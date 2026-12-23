<?php

namespace Database\Factories;

use App\Models\ForgottenAngel;
use App\Models\ForgottenAngelTag;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForgottenAngelTag>
 */
class ForgottenAngelTagFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'forgotten_angel_id' => ForgottenAngel::factory(),
            'tag_code' => Barcode::newCode(ForgottenAngelTag::CODE_PREFIX),
        ];
    }

    public function received(): static
    {
        return $this->state(['received_at' => now(), 'received_by' => User::factory()]);
    }
}
