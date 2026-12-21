<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\User;
use App\Services\ContractDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class ContractExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_download_a_contract_pdf(): void
    {
        $contract = Contract::factory()->create();

        $this->get(route('contracts.download', ['contract' => $contract, 'format' => 'pdf']))
            ->assertRedirect(route('login'));
    }

    public function test_lawyer_can_download_a_completed_contract_as_word_or_pdf(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $contract = $this->completedContract('Ana Pérez', 'Calle 1');

        $word = $this->actingAs($user)
            ->get(route('contracts.download', $contract));

        $word->assertOk()->assertDownload();
        $this->assertStringEndsWith('.docx', (string) $word->headers->get('content-disposition'));

        $pdf = $this->actingAs($user)
            ->get(route('contracts.download', ['contract' => $contract, 'format' => 'pdf']));

        $pdf->assertOk()->assertDownload();
        $this->assertStringEndsWith('.pdf', (string) $pdf->headers->get('content-disposition'));

        $file = $pdf->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($file->getFile()->getPathname()));
    }

    public function test_lawyer_can_download_bulk_contracts_as_a_pdf_zip(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $contract = $this->completedContract('Luis Mora', 'Calle 2');

        $this->actingAs($user)
            ->withSession(['bulk_contract_ids' => [$contract->id]])
            ->get(route('contracts.bulk.zip', ['format' => 'pdf']))
            ->assertOk()
            ->assertDownload('contratos-pdf.zip');

        $response = $this->actingAs($user)
            ->withSession(['bulk_contract_ids' => [$contract->id]])
            ->get(route('contracts.bulk.zip', ['format' => 'pdf']));

        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getFile()->getPathname()));
        $this->assertSame(1, $zip->numFiles);
        $this->assertStringEndsWith('.pdf', (string) $zip->getNameIndex(0));
        $contents = $zip->getFromIndex(0);
        $zip->close();

        $this->assertNotFalse($contents);
        $this->assertStringStartsWith('%PDF', $contents);
    }

    public function test_an_unknown_export_format_is_rejected(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $contract = $this->completedContract('Mario Tomas', 'Calle 3');

        $this->actingAs($user)
            ->from(route('contracts.show', $contract))
            ->get(route('contracts.download', ['contract' => $contract, 'format' => 'txt']))
            ->assertRedirect(route('contracts.show', $contract))
            ->assertSessionHasErrors('format');
    }

    private function completedContract(string $clientName, string $address): Contract
    {
        $docx = DocxFile::make([
            'Cliente: ${client_name}',
            'Dirección: ${address}',
        ]);
        $stored = 'templates/'.uniqid('plantilla-', true).'.docx';
        Storage::disk('local')->put($stored, file_get_contents($docx) ?: '');
        unlink($docx);

        $template = ContractTemplate::factory()->create([
            'file_path' => $stored,
            'original_file_path' => $stored,
            'fields' => [
                [
                    'name' => 'client_name',
                    'label' => 'Nombre',
                    'type' => 'text',
                    'sample_text' => $clientName,
                ],
                [
                    'name' => 'address',
                    'label' => 'Dirección',
                    'type' => 'text',
                    'sample_text' => $address,
                ],
            ],
        ]);

        $contract = Contract::factory()->create([
            'client_id' => Client::factory()->create(['name' => $clientName])->id,
            'contract_template_id' => $template->id,
            'data' => [
                'client_name' => $clientName,
                'address' => $address,
            ],
            'status' => ContractStatus::Completed,
        ]);

        app(ContractDocumentService::class)->generate($contract->fresh(['template']));

        return $contract->refresh();
    }
}
