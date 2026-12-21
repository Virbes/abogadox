<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $clients = Client::query()
            ->withCount('contracts')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('clients/Index', [
            'clients' => $clients->getCollection()
                ->map(fn (Client $client): array => [
                    'id' => $client->id,
                    'name' => $client->name,
                    'email' => $client->email,
                    'phone' => $client->phone,
                    'contracts_count' => $client->contracts_count,
                ])
                ->values(),
            'filters' => [
                'search' => $search,
            ],
            'pagination' => [
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
                'total' => $clients->total(),
                'prev_url' => $clients->previousPageUrl(),
                'next_url' => $clients->nextPageUrl(),
            ],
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
        $client->load(['contracts.template']);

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
