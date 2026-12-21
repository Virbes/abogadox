<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\FormRequest;
use App\Models\User;
use App\Services\ContractTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class GenderFieldTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_can_save_a_gender_field(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'por otra parte ', 'yellow' => false],
                ['text' => 'la', 'yellow' => true],
                ['text' => ' C. ', 'yellow' => false],
                ['text' => 'Flor de María', 'yellow' => true],
            ],
        ]);
        $file = new UploadedFile(
            $path,
            'contrato.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );

        $response = $this->actingAs($user)->post(route('templates.store'), [
            'name' => 'Transmisión',
            'file' => $file,
        ]);
        $draft = basename(parse_url($response->headers->get('Location') ?? '', PHP_URL_PATH) ?: '');
        $payload = app(ContractTemplateService::class)->draft($draft);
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
                    'label' => 'Nombre del adquirente',
                    'fill_mode' => 'user',
                ];
        }

        $this->actingAs($user)
            ->post(route('templates.confirm', $draft), ['decisions' => $decisions])
            ->assertRedirect();

        $template = ContractTemplate::query()->first();
        $this->assertNotNull($template);
        $this->assertSame('gender', $template->fields[0]['type']);
        $this->assertSame('el', $template->fields[0]['male_text']);
        $this->assertSame('la', $template->fields[0]['female_text']);
        $this->assertSame('text', $template->fields[1]['type']);

        unlink($path);
    }

    public function test_the_form_stores_the_word_for_the_chosen_gender(): void
    {
        Storage::fake('local');

        $docx = DocxFile::make(['${tratamiento} C. ${buyer_name}']);
        $stored = 'templates/genero.docx';
        Storage::disk('local')->put($stored, file_get_contents($docx) ?: '');

        $template = ContractTemplate::factory()->create([
            'file_path' => $stored,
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
                [
                    'name' => 'buyer_name',
                    'label' => 'Nombre del adquirente',
                    'type' => 'text',
                    'sample_text' => 'Flor de María',
                ],
            ],
        ]);
        $contract = Contract::factory()->create([
            'contract_template_id' => $template->id,
            'status' => ContractStatus::PendingClient,
            'data' => [],
        ]);
        $formRequest = FormRequest::factory()->create([
            'contract_id' => $contract->id,
            'submitted_at' => null,
        ]);

        $this->post(route('public-forms.store', $formRequest->token), [
            'data' => [
                'tratamiento' => 'hombre',
                'buyer_name' => 'Juan Pérez',
            ],
        ])->assertRedirect();

        $contract->refresh();
        $this->assertSame('el', $contract->data['tratamiento']);
        $this->assertSame('Juan Pérez', $contract->data['buyer_name']);

        $generated = Storage::disk('local')->path((string) $contract->generated_file_path);
        $zip = new ZipArchive;
        $zip->open($generated);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('el C. Juan Pérez', $xml);

        unlink($docx);
    }

    public function test_excel_accepts_the_gender_word_and_rejects_other_text(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $docx = DocxFile::make(['${tratamiento} C. ${buyer_name}']);
        $stored = 'templates/genero.docx';
        Storage::disk('local')->put($stored, file_get_contents($docx) ?: '');

        $template = ContractTemplate::factory()->create([
            'file_path' => $stored,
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
                [
                    'name' => 'buyer_name',
                    'label' => 'Nombre del adquirente',
                    'type' => 'text',
                    'sample_text' => 'Flor de María',
                ],
            ],
        ]);

        $spreadsheet = $this->spreadsheet([
            ['cliente', 'Tratamiento', 'Nombre del adquirente'],
            ['Juan Pérez', 'El', 'Juan Pérez'],
            ['Ana López', 'ellos', 'Ana López'],
        ]);

        $this->actingAs($user)
            ->post(route('contracts.bulk.store'), [
                'contract_template_id' => $template->id,
                'file' => $spreadsheet,
            ])
            ->assertRedirect(route('contracts.bulk'));

        $this->assertSame(1, Contract::query()->count());
        $this->assertSame('el', Contract::query()->first()?->data['tratamiento']);

        unlink($docx);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function spreadsheet(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile(
            $path,
            'contratos.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }
}
