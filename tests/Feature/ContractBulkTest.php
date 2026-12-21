<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\DocxFile;
use Tests\TestCase;

class ContractBulkTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_use_the_excel_flow(): void
    {
        $this->get(route('contracts.bulk'))->assertRedirect(route('login'));
    }

    public function test_lawyer_can_download_a_sample_spreadsheet(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('contracts.bulk.sample', $template));

        $response->assertOk()->assertDownload();

        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);

        $sheet = IOFactory::load($file->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(
            ['cliente', 'Client Name', 'Start Date', 'Monthly Rent'],
            $sheet->rangeToArray('A1:D1')[0],
        );
    }

    public function test_valid_rows_generate_contracts_and_invalid_rows_are_reported(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $docx = DocxFile::make([
            'Cliente: ${client_name}',
            'Inicio: ${start_date}',
        ]);
        $stored = 'templates/arrendamiento.docx';
        Storage::disk('local')->put($stored, file_get_contents($docx) ?: '');

        $template = ContractTemplate::factory()->create([
            'file_path' => $stored,
            'original_file_path' => $stored,
            'fields' => [
                [
                    'name' => 'client_name',
                    'label' => 'Nombre del cliente',
                    'type' => 'text',
                    'sample_text' => 'Ana Pérez',
                ],
                [
                    'name' => 'start_date',
                    'label' => 'Fecha de inicio',
                    'type' => 'text',
                    'sample_text' => '15 de enero de 2026',
                ],
            ],
        ]);

        $spreadsheet = $this->spreadsheet([
            ['cliente', 'Nombre del cliente', 'Fecha de inicio'],
            ['Ana Pérez', 'Ana Pérez', '15 de enero de 2026'],
            ['Luis Mora', '', '1 de febrero de 2026'],
            ['Mario Tomas', 'Mario Tomas', '20 de marzo de 2026'],
        ]);

        $this->actingAs($user)
            ->post(route('contracts.bulk.store'), [
                'contract_template_id' => $template->id,
                'file' => $spreadsheet,
            ])
            ->assertRedirect(route('contracts.bulk'));

        $this->assertSame(2, Contract::query()->count());
        $this->assertSame(ContractStatus::Completed, Contract::query()->first()?->status);

        $generated = Contract::query()->first();
        $this->assertNotNull($generated?->generated_file_path);
        Storage::disk('local')->assertExists((string) $generated?->generated_file_path);

        $this->actingAs($user)
            ->get(route('contracts.bulk'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('contracts/Bulk')
                ->has('result.created', 2)
                ->where('result.errors.0.row', 3)
                ->where('result.errors.0.message', 'Falta Nombre del cliente.'));

        $zipResponse = $this->actingAs($user)->get(route('contracts.bulk.zip'));
        $zipResponse->assertOk();

        unlink($docx);
    }

    public function test_import_still_accepts_internal_field_names_as_headers(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $docx = DocxFile::make([
            'Cliente: ${client_name}',
            'Inicio: ${start_date}',
        ]);
        $stored = 'templates/arrendamiento.docx';
        Storage::disk('local')->put($stored, file_get_contents($docx) ?: '');

        $template = ContractTemplate::factory()->create([
            'file_path' => $stored,
            'original_file_path' => $stored,
            'fields' => [
                [
                    'name' => 'client_name',
                    'label' => 'Nombre del cliente',
                    'type' => 'text',
                    'sample_text' => 'Ana Pérez',
                ],
                [
                    'name' => 'start_date',
                    'label' => 'Fecha de inicio',
                    'type' => 'text',
                    'sample_text' => '15 de enero de 2026',
                ],
            ],
        ]);

        $spreadsheet = $this->spreadsheet([
            ['cliente', 'client_name', 'start_date'],
            ['Ana Pérez', 'Ana Pérez', '15 de enero de 2026'],
        ]);

        $this->actingAs($user)
            ->post(route('contracts.bulk.store'), [
                'contract_template_id' => $template->id,
                'file' => $spreadsheet,
            ])
            ->assertRedirect(route('contracts.bulk'));

        $this->assertSame(1, Contract::query()->count());

        unlink($docx);
    }

    public function test_lawyer_can_open_a_template_detail_page(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create(['name' => 'Arrendamiento']);

        $this->actingAs($user)
            ->get(route('templates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('templates/Index')
                ->has('templates', 1)
                ->where('templates.0.name', 'Arrendamiento')
                ->where('templates.0.fields_count', 3)
                ->missing('templates.0.fields'));

        $this->actingAs($user)
            ->get(route('templates.show', $template))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('templates/Show')
                ->where('template.name', 'Arrendamiento')
                ->has('template.fields', 3)
                ->where('template.fields.0.label', 'Client Name'));
    }

    public function test_lawyer_can_update_field_labels(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create();

        $this->actingAs($user)
            ->post(route('templates.fields.update', $template), [
                'fields' => [
                    ['name' => 'client_name', 'label' => 'Nombre del cliente'],
                    ['name' => 'start_date', 'label' => 'Fecha de inicio'],
                    ['name' => 'monthly_rent', 'label' => 'Renta mensual'],
                ],
            ])
            ->assertRedirect(route('templates.show', $template));

        $template->refresh();

        $this->assertSame('Nombre del cliente', $template->fields[0]['label']);
        $this->assertSame('Fecha de inicio', $template->fields[1]['label']);
        $this->assertSame('Renta mensual', $template->fields[2]['label']);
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
