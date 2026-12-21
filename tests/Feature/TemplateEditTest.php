<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\User;
use App\Services\ContractTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocxFile;
use Tests\TestCase;

class TemplateEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_lawyer_can_review_an_existing_template_again(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'la', 'yellow' => true],
                ['text' => ' C. ', 'yellow' => false],
                ['text' => 'Flor de María', 'yellow' => true],
            ],
        ]);
        $stored = 'templates/originals/original.docx';
        Storage::disk('local')->put($stored, file_get_contents($path) ?: '');

        $template = ContractTemplate::factory()->create([
            'name' => 'Transmisión',
            'file_path' => 'templates/prepared.docx',
            'original_file_path' => $stored,
            'fields' => [
                [
                    'name' => 'tratamiento',
                    'label' => 'Tratamiento',
                    'type' => 'gender',
                    'sample_text' => 'la',
                    'male_text' => 'el',
                    'female_text' => 'la',
                ],
            ],
        ]);
        Storage::disk('local')->put('templates/prepared.docx', 'docx');

        $response = $this->actingAs($user)->post(route('templates.edit', $template), [
            'name' => 'Transmisión editada',
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/templates/review/', $response->headers->get('Location') ?? '');

        $draft = basename(parse_url($response->headers->get('Location') ?? '', PHP_URL_PATH) ?: '');
        $payload = app(ContractTemplateService::class)->draft($draft);
        $this->assertSame($template->id, $payload['template_id']);
        $this->assertSame('Transmisión editada', $payload['name']);

        $decisions = [];

        foreach ($payload['candidates'] as $candidate) {
            $decisions[$candidate['id']] = $candidate['text'] === 'la'
                ? [
                    'action' => 'field',
                    'name' => 'tratamiento',
                    'label' => 'Tratamiento',
                    'fill_mode' => 'gender',
                    'male_text' => 'el',
                    'female_text' => 'la',
                ]
                : [
                    'action' => 'field',
                    'name' => 'buyer_name',
                    'label' => 'Nombre',
                    'fill_mode' => 'user',
                ];
        }

        $this->actingAs($user)
            ->post(route('templates.confirm', $draft), ['decisions' => $decisions])
            ->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertSame('Transmisión editada', $template->name);
        $this->assertSame(['tratamiento', 'buyer_name'], $template->fieldNames());
        $this->assertSame(1, ContractTemplate::query()->count());
        Storage::disk('local')->assertMissing('templates/prepared.docx');

        unlink($path);
    }

    public function test_a_template_with_contracts_cannot_be_reviewed_again(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create();
        Contract::factory()->create([
            'contract_template_id' => $template->id,
        ]);

        $this->actingAs($user)
            ->from(route('templates.show', $template))
            ->post(route('templates.edit', $template), [
                'name' => $template->name,
            ])
            ->assertRedirect(route('templates.show', $template))
            ->assertSessionHasErrors('file');
    }

    public function test_lawyer_can_change_a_text_field_to_gender(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create([
            'fields' => [
                [
                    'name' => 'tratamiento',
                    'label' => 'Tratamiento',
                    'type' => 'text',
                    'sample_text' => 'la',
                ],
            ],
        ]);

        $this->actingAs($user)
            ->post(route('templates.fields.update', $template), [
                'fields' => [
                    [
                        'name' => 'tratamiento',
                        'label' => 'Prefijo',
                        'type' => 'gender',
                        'male_text' => 'el',
                        'female_text' => 'la',
                    ],
                ],
            ])
            ->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertSame('gender', $template->fields[0]['type']);
        $this->assertSame('el', $template->fields[0]['male_text']);
        $this->assertSame('Prefijo', $template->fields[0]['label']);
    }
}
