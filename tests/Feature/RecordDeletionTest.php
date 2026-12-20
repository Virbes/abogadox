<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\FormRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecordDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_delete_records(): void
    {
        $client = Client::factory()->create();
        $contract = Contract::factory()->create();
        $template = ContractTemplate::factory()->create();

        $this->delete(route('clients.destroy', $client))->assertRedirect(route('login'));
        $this->delete(route('contracts.destroy', $contract))->assertRedirect(route('login'));
        $this->delete(route('templates.destroy', $template))->assertRedirect(route('login'));
    }

    public function test_lawyer_can_delete_a_client_and_their_contracts(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $client = Client::factory()->create();
        $contract = Contract::factory()->create([
            'client_id' => $client->id,
            'generated_file_path' => 'contracts/demo.docx',
        ]);
        FormRequest::factory()->create(['contract_id' => $contract->id]);
        Storage::disk('local')->put('contracts/demo.docx', 'docx');

        $this->actingAs($user)
            ->delete(route('clients.destroy', $client))
            ->assertRedirect(route('clients.index'));

        $this->assertModelMissing($client);
        $this->assertModelMissing($contract);
        Storage::disk('local')->assertMissing('contracts/demo.docx');
    }

    public function test_lawyer_can_delete_a_contract(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $contract = Contract::factory()->create([
            'generated_file_path' => 'contracts/one.docx',
        ]);
        Storage::disk('local')->put('contracts/one.docx', 'docx');

        $this->actingAs($user)
            ->delete(route('contracts.destroy', $contract))
            ->assertRedirect(route('contracts.index'));

        $this->assertModelMissing($contract);
        Storage::disk('local')->assertMissing('contracts/one.docx');
    }

    public function test_lawyer_can_delete_an_unused_template(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create([
            'file_path' => 'templates/prepared.docx',
            'original_file_path' => 'templates/originals/original.docx',
        ]);
        Storage::disk('local')->put('templates/prepared.docx', 'docx');
        Storage::disk('local')->put('templates/originals/original.docx', 'docx');

        $this->actingAs($user)
            ->delete(route('templates.destroy', $template))
            ->assertRedirect(route('templates.index'));

        $this->assertModelMissing($template);
        Storage::disk('local')->assertMissing('templates/prepared.docx');
        Storage::disk('local')->assertMissing('templates/originals/original.docx');
    }

    public function test_a_template_with_contracts_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $template = ContractTemplate::factory()->create();
        Contract::factory()->create([
            'contract_template_id' => $template->id,
        ]);

        $this->actingAs($user)
            ->delete(route('templates.destroy', $template))
            ->assertRedirect(route('templates.index'));

        $this->assertModelExists($template);
    }
}
