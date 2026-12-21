<?php

namespace App\Http\Controllers;

use App\Models\ContractTemplate;
use App\Services\ContractSpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContractBulkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('contracts/Bulk', [
            'templates' => ContractTemplate::query()
                ->latest()
                ->get(['id', 'name']),
            'result' => session('bulk_result'),
        ]);
    }

    public function sample(ContractTemplate $template, ContractSpreadsheetService $spreadsheets): BinaryFileResponse
    {
        return $spreadsheets->downloadSample($template);
    }

    public function store(Request $request, ContractSpreadsheetService $spreadsheets): RedirectResponse
    {
        $validated = $request->validate([
            'contract_template_id' => ['required', 'exists:contract_templates,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ], [
            'contract_template_id.required' => 'Debes elegir una plantilla.',
            'contract_template_id.exists' => 'La plantilla seleccionada no existe.',
            'file.required' => 'Debes subir el Excel con los datos.',
            'file.mimes' => 'El archivo debe ser .xlsx, .xls o .csv.',
            'file.max' => 'El archivo no puede pesar más de 10 MB.',
        ]);

        $template = ContractTemplate::query()->findOrFail((int) $validated['contract_template_id']);
        $file = $request->file('file');

        if ($file === null) {
            return back()->withErrors([
                'file' => 'No se pudo leer el Excel.',
            ]);
        }

        $result = $spreadsheets->import($template, $file);

        $request->session()->put(
            'bulk_contract_ids',
            array_map(fn (array $contract): int => $contract['id'], $result['created']),
        );

        Inertia::flash('toast', [
            'type' => $result['created'] === [] ? 'error' : 'success',
            'message' => count($result['created']).' contratos generados.',
        ]);

        return to_route('contracts.bulk')->with('bulk_result', $result);
    }

    public function zip(Request $request, ContractSpreadsheetService $spreadsheets): BinaryFileResponse|RedirectResponse
    {
        $format = $request->validate([
            'format' => ['nullable', 'in:docx,pdf'],
        ], [
            'format.in' => 'El formato debe ser Word o PDF.',
        ])['format'] ?? 'docx';

        /** @var list<int> $ids */
        $ids = $request->session()->get('bulk_contract_ids', []);

        try {
            return $spreadsheets->downloadZip($ids, is_string($format) ? $format : 'docx');
        } catch (RuntimeException) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se pudo generar el ZIP en PDF.',
            ]);

            return back(fallback: route('contracts.bulk'));
        }
    }
}
