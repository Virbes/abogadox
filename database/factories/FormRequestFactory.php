<?php

namespace Database\Factories;

use App\Models\Contract;
use App\Models\FormRequest;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FormRequest>
 */
class FormRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contract_id' => Contract::factory(),
            'token' => Str::random(64),
            'expires_at' => now()->addDays(7),
            'submitted_at' => null,
        ];
    }
}
