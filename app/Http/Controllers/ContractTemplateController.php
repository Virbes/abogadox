<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidContractTemplateException;
use App\Models\ContractTemplate;
use App\Services\ContractTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ContractTemplateController extends Controller
{
    public function index(): Response
    {
        $templates = ContractTemplate::query()
            ->withCount('contracts')
            ->latest()
            ->get()
            ->map(fn (ContractTemplate $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'fields' => $template->fields,
                'contracts_count' => $template->contracts_count,
                'created_at' => $template->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            ]);

        return Inertia::render('templates/Index', [
            'templates' => $templates,
        ]);
    }

    public function store(Request $request, ContractTemplateService $templates): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:docx', 'max:10240'],
        ], [
            'name.required' => 'El nombre de la plantilla es obligatorio.',
            'file.required' => 'Debes subir un archivo .docx.',
            'file.mimes' => 'La plantilla debe ser un archivo .docx.',
            'file.max' => 'La plantilla no puede pesar más de 10 MB.',
        ]);

        $file = $request->file('file');
        $sourcePath = $file?->getRealPath();

        if ($file === null || $sourcePath === false || $sourcePath === null) {
            return back()->withErrors([
                'file' => 'No se pudo leer la plantilla. Revisa que sea un archivo .docx válido.',
            ]);
        }

        try {
            $detection = $templates->detectHighlights($sourcePath);

            if ($detection->hasHighlights()) {
                $draft = $templates->startDraft($file, $validated['name']);

                return to_route('templates.review', $draft['draft']);
            }

            $result = $templates->store($file, $validated['name']);
        } catch (InvalidContractTemplateException $exception) {
            return back()->withErrors([
                'file' => $this->translateTemplateError($exception->getMessage()),
            ]);
        }

        $message = 'Plantilla guardada. Se detectaron '.count($result['inspection']->placeholders).' marcadores.';

        if ($result['inspection']->hasSplitPlaceholders()) {
            $message .= ' Word había partido estos marcadores y se repararon: '.implode(', ', $result['inspection']->splitPlaceholders).'.';
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('templates.index');
    }

    public function review(string $draft, ContractTemplateService $templates): Response
    {
        $payload = $this->draftOrAbort($draft, $templates);

        return Inertia::render('templates/Review', [
            'draft' => $draft,
            'templateName' => $payload['name'],
            'placeholders' => $payload['placeholders'],
            'candidates' => array_map(
                fn (array $candidate): array => [
                    'id' => $candidate['id'],
                    'text' => $candidate['text'],
                    'occurrences' => $candidate['occurrences'],
                    'suggested_action' => $candidate['suggested_action'],
                ],
                $payload['candidates'],
            ),
            'preview' => $payload['preview'],
        ]);
    }

    public function confirm(Request $request, string $draft, ContractTemplateService $templates): RedirectResponse
    {
        $this->draftOrAbort($draft, $templates);

        $validated = $request->validate([
            'decisions' => ['required', 'array'],
            'decisions.*.action' => ['required', 'in:field,fixed,ignore'],
            'decisions.*.name' => ['nullable', 'string', 'max:64'],
            'decisions.*.label' => ['nullable', 'string', 'max:255'],
        ], [
            'decisions.required' => 'Revisa cada fragmento resaltado antes de guardar.',
            'decisions.*.action.required' => 'Elige qué hacer con cada fragmento resaltado.',
            'decisions.*.action.in' => 'Cada fragmento debe ser un campo, texto fijo o ignorado.',
        ]);

        try {
            $template = $templates->confirmDraft($draft, $validated['decisions']);
        } catch (InvalidContractTemplateException $exception) {
            return back()->withErrors([
                'decisions' => $this->translateTemplateError($exception->getMessage()),
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Plantilla preparada. Se guardaron '.count($template->fieldNames()).' campos.',
        ]);

        return to_route('templates.index');
    }

    public function updateFields(Request $request, ContractTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'fields' => ['required', 'array'],
            'fields.*.name' => ['required', 'string'],
            'fields.*.label' => ['required', 'string', 'max:255'],
        ], [
            'fields.*.label.required' => 'Cada campo necesita un nombre para el formulario.',
            'fields.*.label.max' => 'El nombre del campo no puede pasar de 255 caracteres.',
        ]);

        $labels = [];

        foreach ($validated['fields'] as $field) {
            $labels[$field['name']] = trim($field['label']);
        }

        $template->update([
            'fields' => array_map(
                function (array $field) use ($labels): array {
                    if (isset($labels[$field['name']]) && $labels[$field['name']] !== '') {
                        $field['label'] = $labels[$field['name']];
                    }

                    return $field;
                },
                $template->fields,
            ),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Nombres de campos actualizados.',
        ]);

        return to_route('templates.index');
    }

    public function destroy(ContractTemplate $template): RedirectResponse
    {
        if ($template->contracts()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se puede eliminar la plantilla porque tiene contratos.',
            ]);

            return to_route('templates.index');
        }

        Storage::disk('local')->delete(array_values(array_unique(array_filter([
            $template->file_path,
            $template->original_file_path,
        ]))));

        $template->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Plantilla eliminada.',
        ]);

        return to_route('templates.index');
    }

    /**
     * @return array{
     *     name: string,
     *     candidates: list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>,
     *     placeholders: list<string>,
     *     preview: list<array{part: string, paragraphs: list<array{segments: list<array{text: string, candidate_id: string|null}>}>}>
     * }
     */
    private function draftOrAbort(string $draft, ContractTemplateService $templates): array
    {
        if (! Str::isUuid($draft)) {
            abort(404);
        }

        try {
            return $templates->draft($draft);
        } catch (InvalidContractTemplateException) {
            abort(404);
        }
    }

    private function translateTemplateError(string $message): string
    {
        if (str_contains($message, 'does not contain any placeholders')) {
            return 'La plantilla no tiene campos. Marca al menos un fragmento como campo o usa marcadores ${nombre_del_campo}.';
        }

        if (str_contains($message, 'invalid or incomplete placeholders')) {
            return 'La plantilla tiene marcadores incompletos o inválidos. Usa nombres como ${client_name}.';
        }

        if (str_contains($message, 'snake_case')) {
            return 'El nombre del campo debe ir en minúsculas y con guion bajo, por ejemplo buyer_name.';
        }

        if (str_contains($message, 'must be unique')) {
            return 'Cada campo necesita un nombre distinto.';
        }

        if (str_contains($message, 'must be reviewed')) {
            return 'Revisa cada fragmento resaltado antes de guardar.';
        }

        if (str_contains($message, 'draft was not found')) {
            return 'La revisión de esta plantilla ya no está disponible. Súbela de nuevo.';
        }

        return 'No se pudo leer la plantilla. Revisa que sea un archivo .docx válido.';
    }
}
