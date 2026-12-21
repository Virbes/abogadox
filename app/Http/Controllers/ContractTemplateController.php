<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidContractTemplateException;
use App\Models\ContractTemplate;
use App\Services\ContractTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
                'fields_count' => count($template->fields ?? []),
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

        return to_route('templates.show', $result['template']);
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
            'editingTemplateId' => $payload['template_id'] ?? null,
            'existingFields' => $this->existingFields($payload['template_id'] ?? null),
        ]);
    }

    public function edit(Request $request, ContractTemplate $template, ContractTemplateService $templates): RedirectResponse
    {
        if ($template->contracts()->exists()) {
            return back()->withErrors([
                'file' => 'Esta plantilla ya tiene contratos. Puedes cambiar los nombres de los campos, pero no volver a revisar el documento.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:docx', 'max:10240'],
        ], [
            'name.required' => 'El nombre de la plantilla es obligatorio.',
            'file.mimes' => 'La plantilla debe ser un archivo .docx.',
            'file.max' => 'La plantilla no puede pesar más de 10 MB.',
        ]);

        $uploaded = $request->file('file');
        $file = $uploaded instanceof UploadedFile ? $uploaded : $this->originalUpload($template);

        if ($file === null) {
            return back()->withErrors([
                'file' => 'No se encontró el Word original de esta plantilla. Sube el archivo otra vez.',
            ]);
        }

        $sourcePath = $file->getRealPath();

        if ($sourcePath === false) {
            return back()->withErrors([
                'file' => 'No se pudo leer la plantilla. Revisa que sea un archivo .docx válido.',
            ]);
        }

        try {
            $detection = $templates->detectHighlights($sourcePath);

            if ($detection->hasHighlights()) {
                $draft = $templates->startDraft($file, $validated['name'], $template->id);

                return to_route('templates.review', $draft['draft']);
            }

            $result = $templates->store($file, $validated['name']);
        } catch (InvalidContractTemplateException $exception) {
            return back()->withErrors([
                'file' => $this->translateTemplateError($exception->getMessage()),
            ]);
        }

        $previousPaths = array_values(array_unique(array_filter([
            $template->file_path,
            $template->original_file_path,
        ])));

        $template->update([
            'name' => $validated['name'],
            'file_path' => $result['template']->file_path,
            'original_file_path' => $result['template']->original_file_path,
            'fields' => $result['template']->fields,
        ]);

        $result['template']->delete();
        Storage::disk('local')->delete($previousPaths);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Plantilla actualizada.',
        ]);

        return to_route('templates.show', $template);
    }

    public function confirm(Request $request, string $draft, ContractTemplateService $templates): RedirectResponse
    {
        $this->draftOrAbort($draft, $templates);

        $validated = $request->validate([
            'decisions' => ['required', 'array'],
            'decisions.*.action' => ['required', 'in:field,fixed,ignore'],
            'decisions.*.name' => ['nullable', 'string', 'max:64'],
            'decisions.*.label' => ['nullable', 'string', 'max:255'],
            'decisions.*.fill_mode' => ['nullable', 'in:user,gender'],
            'decisions.*.male_text' => ['nullable', 'string', 'max:255'],
            'decisions.*.female_text' => ['nullable', 'string', 'max:255'],
        ], [
            'decisions.required' => 'Revisa cada fragmento resaltado antes de guardar.',
            'decisions.*.action.required' => 'Elige qué hacer con cada fragmento resaltado.',
            'decisions.*.action.in' => 'Cada fragmento debe ser un campo, texto fijo o ignorado.',
            'decisions.*.fill_mode.in' => 'Cada campo debe indicar si lo escribe la persona o si depende del género.',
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

        return to_route('templates.show', $template);
    }

    public function show(ContractTemplate $template): Response
    {
        $template->loadCount('contracts');

        return Inertia::render('templates/Show', [
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'fields' => $template->fields,
                'contracts_count' => $template->contracts_count,
                'created_at' => $template->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'can_edit_document' => $template->contracts_count === 0,
            ],
        ]);
    }

    public function updateFields(Request $request, ContractTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'fields' => ['required', 'array'],
            'fields.*.name' => ['required', 'string'],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => ['nullable', 'in:text,gender'],
            'fields.*.male_text' => ['nullable', 'string', 'max:255'],
            'fields.*.female_text' => ['nullable', 'string', 'max:255'],
        ], [
            'fields.*.label.required' => 'Cada campo necesita un nombre para el formulario.',
            'fields.*.label.max' => 'El nombre del campo no puede pasar de 255 caracteres.',
        ]);

        $updates = [];

        foreach ($validated['fields'] as $field) {
            $updates[$field['name']] = [
                'label' => trim($field['label']),
                'type' => $field['type'] ?? null,
                'male_text' => trim((string) ($field['male_text'] ?? '')),
                'female_text' => trim((string) ($field['female_text'] ?? '')),
            ];
        }

        foreach ($template->fields as $field) {
            $update = $updates[$field['name']] ?? null;
            $type = $update === null ? $field['type'] : ($update['type'] ?? $field['type']);

            if ($type !== 'gender') {
                continue;
            }

            if ($update === null || $update['male_text'] === '' || $update['female_text'] === '') {
                return back()->withErrors([
                    'fields' => 'Un campo de género necesita la palabra para hombre y la palabra para mujer.',
                ]);
            }

            if (mb_strtolower($update['male_text']) === mb_strtolower($update['female_text'])) {
                return back()->withErrors([
                    'fields' => 'La palabra para hombre y la palabra para mujer deben ser distintas.',
                ]);
            }
        }

        $template->update([
            'fields' => array_map(
                function (array $field) use ($updates): array {
                    $update = $updates[$field['name']] ?? null;

                    if ($update === null) {
                        return $field;
                    }

                    if ($update['label'] !== '') {
                        $field['label'] = $update['label'];
                    }

                    if (($update['type'] ?? $field['type']) === 'gender') {
                        $field['type'] = 'gender';
                        $field['male_text'] = $update['male_text'];
                        $field['female_text'] = $update['female_text'];
                    } else {
                        $field['type'] = 'text';
                        $field['male_text'] = null;
                        $field['female_text'] = null;
                    }

                    return $field;
                },
                $template->fields,
            ),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Campos actualizados.',
        ]);

        return to_route('templates.show', $template);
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
     * @return list<array{name: string, label: string, type: string, sample_text: string|null, male_text: string|null, female_text: string|null}>
     */
    private function existingFields(?int $templateId): array
    {
        if ($templateId === null) {
            return [];
        }

        $template = ContractTemplate::query()->find($templateId);

        if ($template === null) {
            return [];
        }

        return array_map(
            fn (array $field): array => [
                'name' => $field['name'],
                'label' => $field['label'],
                'type' => $field['type'],
                'sample_text' => $field['sample_text'] ?? null,
                'male_text' => $field['male_text'] ?? null,
                'female_text' => $field['female_text'] ?? null,
            ],
            $template->fields ?? [],
        );
    }

    private function originalUpload(ContractTemplate $template): ?UploadedFile
    {
        $path = $template->original_file_path ?: $template->file_path;

        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return new UploadedFile(
            Storage::disk('local')->path($path),
            'plantilla.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );
    }

    /**
     * @return array{
     *     name: string,
     *     template_id?: int|null,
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

        if (str_contains($message, 'who fills it')) {
            return 'Cada campo debe indicar si lo escribe la persona o si depende del género.';
        }

        if (str_contains($message, 'word for a man')) {
            return 'Un campo de género necesita la palabra para hombre y la palabra para mujer.';
        }

        if (str_contains($message, 'words must be different')) {
            return 'La palabra para hombre y la palabra para mujer deben ser distintas.';
        }

        if (str_contains($message, 'must be reviewed')) {
            return 'Revisa cada fragmento resaltado antes de guardar.';
        }

        if (str_contains($message, 'draft was not found')) {
            return 'La revisión de esta plantilla ya no está disponible. Súbela de nuevo.';
        }

        if (str_contains($message, 'already has contracts')) {
            return 'Esta plantilla ya tiene contratos. Puedes cambiar los nombres de los campos, pero no volver a revisar el documento.';
        }

        return 'No se pudo leer la plantilla. Revisa que sea un archivo .docx válido.';
    }
}
