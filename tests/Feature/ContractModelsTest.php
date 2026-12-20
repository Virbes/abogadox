<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_models_store_json_data_and_relationships(): void
    {
        $template = ContractTemplate::factory()->create([
            'placeholders' => ['client_name', 'start_date'],
        ]);
        $client = Client::factory()->create();
        $contract = Contract::factory()->create([
            'client_id' => $client->id,
            'contract_template_id' => $template->id,
            'data' => ['client_name' => 'Ana Pérez'],
            'status' => ContractStatus::PendingClient,
        ]);
        $formRequest = FormRequest::factory()->create([
            'contract_id' => $contract->id,
        ]);

        $contract->refresh();

        $this->assertSame(['client_name', 'start_date'], $template->fresh()->placeholders);
        $this->assertSame(['client_name' => 'Ana Pérez'], $contract->data);
        $this->assertSame(ContractStatus::PendingClient, $contract->status);
        $this->assertTrue($client->contracts->contains($contract));
        $this->assertTrue($template->contracts->contains($contract));
        $this->assertTrue($contract->client->is($client));
        $this->assertTrue($contract->template->is($template));
        $this->assertTrue($contract->formRequests->contains($formRequest));
        $this->assertTrue($formRequest->contract->is($contract));
        $this->assertFalse($formRequest->isExpired());
        $this->assertFalse($formRequest->isSubmitted());
    }
}
