<?php

namespace Database\Factories;

use App\Models\ContractTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContractTemplate>
 */
class ContractTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $filePath = 'templates/'.Str::uuid().'.docx';

        return [
            'name' => fake()->words(3, true),
            'file_path' => $filePath,
            'original_file_path' => $filePath,
            'fields' => [
                [
                    'name' => 'client_name',
                    'label' => 'Client Name',
                    'type' => 'text',
                    'sample_text' => 'Ana Pérez',
                ],
                [
                    'name' => 'start_date',
                    'label' => 'Start Date',
                    'type' => 'text',
                    'sample_text' => '15 de enero de 2026',
                ],
                [
                    'name' => 'monthly_rent',
                    'label' => 'Monthly Rent',
                    'type' => 'text',
                    'sample_text' => '10000',
                ],
            ],
        ];
    }
}
