<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Models\FormRequest;
use App\Services\ContractDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicFormController extends Controller
{
    public function show(string $token): Response
    {
        $formRequest = $this->findFormRequest($token);

        if ($formRequest->isSubmitted()) {
            return Inertia::render('public/Closed', [
                'title' => 'Formulario enviado',
                'message' => 'Este formulario ya fue enviado. El abogado revisará tus datos.',
            ]);
        }

        if ($formRequest->isExpired()) {
            return Inertia::render('public/Closed', [
                'title' => 'Enlace vencido',
                'message' => 'Este enlace ya expiró. Pide al abogado un enlace nuevo.',
            ]);
        }

        $contract = $formRequest->contract;
        $fields = collect($contract->template->fields)->map(fn (array $field): array => [
            'name' => $field['name'],
            'label' => $field['label'],
            'sample_text' => $field['sample_text'] ?? null,
        ]);

        return Inertia::render('public/Form', [
            'token' => $formRequest->token,
            'client_name' => $contract->client->name,
            'fields' => $fields,
        ]);
    }

    public function store(Request $request, string $token, ContractDocumentService $documents): RedirectResponse
    {
        $formRequest = $this->findFormRequest($token);

        abort_if($formRequest->isSubmitted() || $formRequest->isExpired(), 403);

        $contract = $formRequest->contract;
        $rules = [];
        $messages = [];

        foreach ($contract->template->fields as $field) {
            $key = 'data.'.$field['name'];
            $rules[$key] = ['required', 'string', 'max:1000'];
            $messages[$key.'.required'] = 'Este campo es obligatorio.';
        }

        $validated = $request->validate($rules, $messages);

        $contract->update([
            'data' => $validated['data'],
            'status' => ContractStatus::Completed,
        ]);

        $formRequest->update([
            'submitted_at' => now(),
        ]);

        $documents->generate($contract->fresh(['template']));

        return to_route('public-forms.show', $token);
    }

    private function findFormRequest(string $token): FormRequest
    {
        return FormRequest::query()
            ->where('token', $token)
            ->with(['contract.client', 'contract.template'])
            ->firstOrFail();
    }
}
