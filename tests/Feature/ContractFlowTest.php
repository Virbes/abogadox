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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class ContractFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_manage_clients_or_contracts(): void
    {
        $contract = Contract::factory()->create();

        $this->get(route('clients.index'))->assertRedirect(route('login'));
        $this->get(route('contracts.index'))->assertRedirect(route('login'));
        $this->get(route('templates.index'))->assertRedirect(route('login'));
        $this->get(route('templates.show', ContractTemplate::factory()->create()))
            ->assertRedirect(route('login'));
        $this->put(route('contracts.update', $contract), [
            'data' => ['client_name' => 'Ana'],
        ])->assertRedirect(route('login'));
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

        $store = $this->actingAs($user)
            ->post(route('templates.store'), [
                'name' => 'Arrendamiento',
                'file' => $file,
            ]);

        $template = ContractTemplate::query()->first();
        $this->assertNotNull($template);
        $store->assertRedirect(route('templates.show', $template));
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

        $confirm = $this->actingAs($user)
            ->post(route('templates.confirm', $draft), ['decisions' => $decisions]);

        $template = ContractTemplate::query()->first();
        $this->assertNotNull($template);
        $confirm->assertRedirect(route('templates.show', $template));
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

    public function test_lawyer_can_edit_a_completed_contract(): void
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
        $contract = Contract::factory()->create([
            'contract_template_id' => $template->id,
            'status' => ContractStatus::Completed,
            'data' => [
                'client_name' => 'Ana Pérez',
                'start_date' => '15 de enero de 2026',
            ],
        ]);

        $this->actingAs($user)
            ->put(route('contracts.update', $contract), [
                'data' => [
                    'client_name' => 'Ana Pérez López',
                    'start_date' => '20 de enero de 2026',
                ],
            ])
            ->assertRedirect(route('contracts.show', $contract));

        $contract->refresh();

        $this->assertSame(ContractStatus::Completed, $contract->status);
        $this->assertSame('Ana Pérez López', $contract->data['client_name']);
        $this->assertNotNull($contract->generated_file_path);

        $generated = Storage::disk('local')->path((string) $contract->generated_file_path);
        $zip = new ZipArchive;
        $zip->open($generated);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('Ana Pérez López', $xml);
        $this->assertStringContainsString('20 de enero de 2026', $xml);

        unlink($docx);
    }

    public function test_a_new_link_lets_the_client_edit_previous_answers(): void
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
        $contract = Contract::factory()->create([
            'contract_template_id' => $template->id,
            'status' => ContractStatus::Completed,
            'data' => [
                'client_name' => 'Ana Pérez',
                'start_date' => '15 de enero de 2026',
            ],
        ]);
        $submitted = FormRequest::factory()->create([
            'contract_id' => $contract->id,
            'submitted_at' => now(),
        ]);

        $this->get(route('public-forms.show', $submitted->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/Closed')
                ->where('success', true)
                ->missing('message'));

        $this->actingAs($user)
            ->post(route('contracts.link', $contract))
            ->assertRedirect(route('contracts.show', $contract));

        $contract->refresh();
        $this->assertSame(ContractStatus::PendingClient, $contract->status);

        $editLink = FormRequest::query()->where('contract_id', $contract->id)->latest('id')->first();
        $this->assertNotNull($editLink);
        $this->assertNotSame($submitted->token, $editLink->token);

        $this->get(route('public-forms.show', $editLink->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/Form')
                ->where('editing', true)
                ->where('fields.0.value', 'Ana Pérez')
                ->where('fields.1.value', '15 de enero de 2026'));

        $this->post(route('public-forms.store', $editLink->token), [
            'data' => [
                'client_name' => 'Ana Pérez López',
                'start_date' => '20 de enero de 2026',
            ],
        ])->assertRedirect(route('public-forms.show', $editLink->token));

        $contract->refresh();
        $editLink->refresh();

        $this->assertSame(ContractStatus::Completed, $contract->status);
        $this->assertSame('Ana Pérez López', $contract->data['client_name']);
        $this->assertNotNull($editLink->submitted_at);

        $generated = Storage::disk('local')->path((string) $contract->generated_file_path);
        $zip = new ZipArchive;
        $zip->open($generated);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('Ana Pérez López', $xml);

        unlink($docx);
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
