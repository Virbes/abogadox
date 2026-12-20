<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(): Response
    {
        $clients = Client::query()
            ->withCount('contracts')
            ->latest()
            ->get()
            ->map(fn (Client $client): array => [
                'id' => $client->id,
                'name' => $client->name,
                'email' => $client->email,
                'phone' => $client->phone,
                'contracts_count' => $client->contracts_count,
            ]);

        return Inertia::render('clients/Index', [
            'clients' => $clients,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('clients/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'El nombre del cliente es obligatorio.',
            'email.email' => 'El correo no es válido.',
        ]);

        $client = Client::query()->create($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente creado.']);

        return to_route('clients.show', $client);
    }

    public function show(Client $client): Response
    {
        $client->load(['contracts.template', 'contracts.formRequests']);

        return Inertia::render('clients/Show', [
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'email' => $client->email,
                'phone' => $client->phone,
            ],
            'contracts' => $client->contracts->map(fn (Contract $contract): array => [
                'id' => $contract->id,
                'status' => $contract->status->value,
                'template_name' => $contract->template->name,
                'created_at' => $contract->created_at?->format('d/m/Y'),
            ]),
            'templates' => ContractTemplate::query()
                ->latest()
                ->get(['id', 'name']),
        ]);
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->load('contracts');

        foreach ($client->contracts as $contract) {
            if (filled($contract->generated_file_path)) {
                Storage::disk('local')->delete($contract->generated_file_path);
            }
        }

        $client->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Cliente eliminado.',
        ]);

        return to_route('clients.index');
    }
}
