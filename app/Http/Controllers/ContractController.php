<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\FormRequest;
use App\Services\ContractDocumentService;
use App\Services\ContractPdfConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $contracts = Contract::query()
            ->with(['client', 'template'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereHas('client', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', '%'.$search.'%');
                    })->orWhereHas('template', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', '%'.$search.'%');
                    });
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('contracts/Index', [
            'contracts' => $contracts->getCollection()
                ->map(fn (Contract $contract): array => [
                    'id' => $contract->id,
                    'status' => $contract->status->value,
                    'client_name' => $contract->client->name,
                    'template_name' => $contract->template->name,
                    'created_at' => $contract->created_at?->format('d/m/Y'),
                ])
                ->values(),
            'filters' => [
                'search' => $search,
            ],
            'pagination' => [
                'current_page' => $contracts->currentPage(),
                'last_page' => $contracts->lastPage(),
                'total' => $contracts->total(),
                'prev_url' => $contracts->previousPageUrl(),
                'next_url' => $contracts->nextPageUrl(),
            ],
        ]);
    }

    public function store(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'contract_template_id' => ['required', 'exists:contract_templates,id'],
        ], [
            'contract_template_id.required' => 'Debes elegir una plantilla.',
            'contract_template_id.exists' => 'La plantilla seleccionada no existe.',
        ]);

        $contract = Contract::query()->create([
            'client_id' => $client->id,
            'contract_template_id' => $validated['contract_template_id'],
            'data' => [],
            'status' => ContractStatus::PendingClient,
        ]);

        $this->createFormRequest($contract);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contrato creado. Comparte el enlace con el cliente.']);

        return to_route('contracts.show', $contract);
    }

    public function show(Contract $contract): Response
    {
        $contract->load(['client', 'template', 'formRequests']);

        $latestFormRequest = $contract->formRequests->sortByDesc('id')->first();
        $fields = collect($contract->template->fields)->map(function (array $field) use ($contract): array {
            $raw = $contract->data[$field['name']] ?? null;
            $value = $raw === null || $raw === '' ? null : trim((string) $raw);

            return [
                'name' => $field['name'],
                'label' => $field['label'],
                'type' => $field['type'],
                'sample_text' => $field['sample_text'] ?? null,
                'male_text' => $field['male_text'] ?? null,
                'female_text' => $field['female_text'] ?? null,
                'value' => $value,
            ];
        });

        return Inertia::render('contracts/Show', [
            'contract' => [
                'id' => $contract->id,
                'status' => $contract->status->value,
                'client' => [
                    'id' => $contract->client->id,
                    'name' => $contract->client->name,
                ],
                'template_name' => $contract->template->name,
                'can_download' => filled($contract->generated_file_path),
            ],
            'fields' => $fields,
            'form_request' => $latestFormRequest ? [
                'url' => route('public-forms.show', $latestFormRequest->token),
                'expires_at' => $latestFormRequest->expires_at->format('d/m/Y H:i'),
                'submitted_at' => $latestFormRequest->submitted_at?->format('d/m/Y H:i'),
                'expired' => $latestFormRequest->isExpired(),
                'submitted' => $latestFormRequest->isSubmitted(),
            ] : null,
        ]);
    }

    public function update(Request $request, Contract $contract, ContractDocumentService $documents): RedirectResponse
    {
        $contract->load('template');

        $rules = [];
        $messages = [];

        foreach ($contract->template->fields as $field) {
            $key = 'data.'.$field['name'];
            $rules[$key] = ['required', 'string', 'max:1000'];
            $messages[$key.'.required'] = 'Este campo es obligatorio.';
        }

        $validated = $request->validate($rules, $messages);

        $contract->update([
            'data' => $contract->template->normalizeSubmittedData($validated['data']),
            'status' => ContractStatus::Completed,
        ]);

        $documents->generate($contract->fresh(['template']));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Contrato actualizado.',
        ]);

        return to_route('contracts.show', $contract);
    }

    public function refreshLink(Contract $contract): RedirectResponse
    {
        $this->createFormRequest($contract);

        if ($contract->status === ContractStatus::Completed) {
            $contract->update([
                'status' => ContractStatus::PendingClient,
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Se generó un enlace nuevo. El cliente verá los datos anteriores.',
        ]);

        return to_route('contracts.show', $contract);
    }

    public function download(Request $request, Contract $contract, ContractPdfConverter $pdf): StreamedResponse|BinaryFileResponse|RedirectResponse
    {
        $contract->loadMissing('client');

        abort_unless(filled($contract->generated_file_path), 404);
        abort_unless(Storage::disk('local')->exists($contract->generated_file_path), 404);

        $validated = $request->validate([
            'format' => ['nullable', 'in:docx,pdf'],
        ], [
            'format.in' => 'El formato debe ser Word o PDF.',
        ]);
        $format = is_string($validated['format'] ?? null) ? $validated['format'] : 'docx';

        $basename = Str::slug($contract->client->name.'-contrato-'.$contract->id);

        if ($format === 'docx') {
            return Storage::disk('local')->download($contract->generated_file_path, $basename.'.docx');
        }

        try {
            $pdfPath = $pdf->convert(Storage::disk('local')->path($contract->generated_file_path));
        } catch (RuntimeException) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se pudo generar el PDF.',
            ]);

            return back(fallback: route('contracts.show', $contract));
        }

        return response()->download($pdfPath, $basename.'.pdf', [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        if (filled($contract->generated_file_path)) {
            Storage::disk('local')->delete($contract->generated_file_path);
        }

        $contract->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Contrato eliminado.',
        ]);

        return back(fallback: route('contracts.index'));
    }

    private function createFormRequest(Contract $contract): FormRequest
    {
        return $contract->formRequests()->create([
            'token' => Str::random(48),
            'expires_at' => now()->addDays(7),
        ]);
    }
}
