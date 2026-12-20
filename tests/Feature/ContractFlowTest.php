<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\FormRequest;
use App\Models\User;
use App\Services\ContractTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class ContractFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_manage_clients_or_contracts(): void
    {
        $this->get(route('clients.index'))->assertRedirect(route('login'));
        $this->get(route('contracts.index'))->assertRedirect(route('login'));
        $this->get(route('templates.index'))->assertRedirect(route('login'));
    }

    public function test_lawyer_can_upload_a_template_create_a_contract_and_download_the_filled_document(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $path = DocxFile::make([
            'Cliente: ${client_name}',
            'Inicio: ${start_date}',
            'Renta: ${monthly_rent}',
        ]);
        $file = new UploadedFile(
            $path,
            'arrendamiento.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );

        $this->actingAs($user)
            ->post(route('templates.store'), [
                'name' => 'Arrendamiento',
                'file' => $file,
            ])
            ->assertRedirect(route('templates.index'));

        $template = ContractTemplate::query()->first();
        $this->assertNotNull($template);
        $this->assertSame(['client_name', 'start_date', 'monthly_rent'], $template->fieldNames());

        $this->actingAs($user)
            ->post(route('clients.store'), [
                'name' => 'Ana Pérez',
                'email' => 'ana@example.com',
            ])
            ->assertRedirect();

        $client = Client::query()->first();
        $this->assertNotNull($client);

        $this->actingAs($user)
            ->post(route('clients.contracts.store', $client), [
                'contract_template_id' => $template->id,
            ])
            ->assertRedirect();

        $contract = Contract::query()->first();
        $formRequest = FormRequest::query()->first();

        $this->assertNotNull($contract);
        $this->assertNotNull($formRequest);
        $this->assertSame(ContractStatus::PendingClient, $contract->status);

        $this->get(route('public-forms.show', $formRequest->token))->assertOk();

        $this->post(route('public-forms.store', $formRequest->token), [
            'data' => [
                'client_name' => 'Ana Pérez',
                'start_date' => '2026-01-15',
                'monthly_rent' => '10000',
            ],
        ])->assertRedirect(route('public-forms.show', $formRequest->token));

        $contract->refresh();
        $formRequest->refresh();

        $this->assertSame(ContractStatus::Completed, $contract->status);
        $this->assertNotNull($formRequest->submitted_at);
        $this->assertNotNull($contract->generated_file_path);
        Storage::disk('local')->assertExists($contract->generated_file_path);

        $generated = Storage::disk('local')->path($contract->generated_file_path);
        $zip = new ZipArchive;
        $zip->open($generated);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('Ana Pérez', $xml);
        $this->assertStringContainsString('2026-01-15', $xml);
        $this->assertStringContainsString('10000', $xml);

        $this->actingAs($user)
            ->get(route('contracts.download', $contract))
            ->assertOk();

        $this->get(route('public-forms.show', $formRequest->token))->assertOk();

        unlink($path);
    }

    public function test_prepared_template_fields_are_filled_as_plain_text(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'Comprador: ', 'yellow' => false],
                ['text' => 'Flor de María', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
            [
                ['text' => '---- ', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
        ]);
        $file = new UploadedFile(
            $path,
            'transmision.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );

        $review = $this->actingAs($user)->post(route('templates.store'), [
            'name' => 'Transmisión',
            'file' => $file,
        ]);
        $draft = basename(parse_url($review->headers->get('Location') ?? '', PHP_URL_PATH) ?: '');
        $payload = app(ContractTemplateService::class)->draft($draft);
        $decisions = [];

        foreach ($payload['candidates'] as $candidate) {
            $decisions[$candidate['id']] = $candidate['text'] === 'Flor de María'
                ? ['action' => 'field', 'name' => 'buyer_name', 'label' => 'Nombre del adquirente']
                : ['action' => 'fixed'];
        }

        $this->actingAs($user)
            ->post(route('templates.confirm', $draft), ['decisions' => $decisions])
            ->assertRedirect(route('templates.index'));

        $template = ContractTemplate::query()->first();
        $client = Client::factory()->create(['name' => 'Luis Mora']);

        $this->actingAs($user)
            ->post(route('clients.contracts.store', $client), [
                'contract_template_id' => $template?->id,
            ])
            ->assertRedirect();

        $contract = Contract::query()->first();
        $formRequest = FormRequest::query()->first();
        $this->assertNotNull($contract);
        $this->assertNotNull($formRequest);

        $this->post(route('public-forms.store', $formRequest->token), [
            'data' => ['buyer_name' => 'Luis Mora'],
        ])->assertRedirect(route('public-forms.show', $formRequest->token));

        $contract->refresh();
        $this->assertSame(ContractStatus::Completed, $contract->status);
        $this->assertSame('Luis Mora', $contract->data['buyer_name']);

        $generated = Storage::disk('local')->path((string) $contract->generated_file_path);
        $zip = new ZipArchive;
        $zip->open($generated);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('Luis Mora', $xml);
        $this->assertStringContainsString('---- ', $xml);
        $this->assertStringNotContainsString('Flor de María', $xml);
        $this->assertStringNotContainsString('${buyer_name}', $xml);

        unlink($path);
    }

    public function test_expired_public_links_cannot_be_submitted(): void
    {
        $contract = Contract::factory()->create([
            'status' => ContractStatus::PendingClient,
        ]);
        $formRequest = FormRequest::factory()->create([
            'contract_id' => $contract->id,
            'expires_at' => now()->subDay(),
        ]);

        $this->post(route('public-forms.store', $formRequest->token), [
            'data' => ['client_name' => 'Ana'],
        ])->assertForbidden();
    }
}
