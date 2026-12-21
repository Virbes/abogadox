<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Exports\ContractSampleExport;
use App\Imports\ContractRowsImport;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Support\GenderField;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class ContractSpreadsheetService
{
    public function __construct(
        private ContractDocumentService $documents,
        private ContractPdfConverter $pdf,
    ) {}

    public function downloadSample(ContractTemplate $template): BinaryFileResponse
    {
        $filename = Str::slug($template->name).'-ejemplo.xlsx';

        return Excel::download(new ContractSampleExport($template), $filename);
    }

    /**
     * @return array{
     *     created: list<array{id: int, client_name: string}>,
     *     errors: list<array{row: int, message: string}>
     * }
     */
    public function import(ContractTemplate $template, UploadedFile $file): array
    {
        $sheets = Excel::toArray(new ContractRowsImport, $file);
        $rows = $sheets[0] ?? [];

        if ($rows === []) {
            return [
                'created' => [],
                'errors' => [['row' => 1, 'message' => 'El archivo está vacío.']],
            ];
        }

        $headerError = $this->headerError($template, $rows[0]);

        if ($headerError !== null) {
            return [
                'created' => [],
                'errors' => [['row' => 1, 'message' => $headerError]],
            ];
        }

        $created = [];
        $errors = [];

        foreach (array_slice($rows, 1) as $index => $row) {
            $rowNumber = $index + 2;
            $values = $this->rowValues($template, $row);

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $rowErrors = $this->validateRow($template, $values);

            if ($rowErrors !== []) {
                $errors[] = [
                    'row' => $rowNumber,
                    'message' => implode(' ', $rowErrors),
                ];

                continue;
            }

            $client = Client::query()->create([
                'name' => $values['cliente'],
            ]);

            $data = $template->normalizeSubmittedData($values);
            unset($data['cliente']);

            $contract = Contract::query()->create([
                'client_id' => $client->id,
                'contract_template_id' => $template->id,
                'data' => $data,
                'status' => ContractStatus::Completed,
            ]);

            $this->documents->generate($contract->fresh(['template']));

            $created[] = [
                'id' => $contract->id,
                'client_name' => $client->name,
            ];
        }

        if ($created === [] && $errors === []) {
            $errors[] = [
                'row' => 2,
                'message' => 'El archivo no tiene filas con datos.',
            ];
        }

        return [
            'created' => $created,
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<int>  $contractIds
     */
    public function downloadZip(array $contractIds, string $format = 'docx'): BinaryFileResponse
    {
        $contracts = Contract::query()
            ->with('client')
            ->whereIn('id', $contractIds)
            ->whereNotNull('generated_file_path')
            ->get();

        if ($contracts->isEmpty()) {
            abort(404);
        }

        if ($format === 'pdf') {
            set_time_limit(max(120, $contracts->count() * 30));
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'zip');

        if ($temporaryPath === false) {
            throw new RuntimeException('A temporary ZIP file could not be created.');
        }

        $zipPath = $temporaryPath.'.zip';
        rename($temporaryPath, $zipPath);

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The ZIP file could not be created.');
        }

        $temporaryPdfs = [];

        try {
            foreach ($contracts as $contract) {
                $path = $contract->generated_file_path;

                if ($path === null || ! Storage::disk('local')->exists($path)) {
                    continue;
                }

                $basename = Str::slug($contract->client->name.'-contrato-'.$contract->id);
                $source = Storage::disk('local')->path($path);

                if ($format === 'pdf') {
                    $source = $this->pdf->convert($source);
                    $temporaryPdfs[] = $source;
                    $zip->addFile($source, $basename.'.pdf');

                    continue;
                }

                $zip->addFile($source, $basename.'.docx');
            }

            $zip->close();
        } catch (RuntimeException $exception) {
            $zip->close();
            @unlink($zipPath);

            throw $exception;
        } finally {
            foreach ($temporaryPdfs as $temporaryPdf) {
                @unlink($temporaryPdf);
            }
        }

        $filename = $format === 'pdf' ? 'contratos-pdf.zip' : 'contratos.zip';

        return response()->download($zipPath, $filename)->deleteFileAfterSend(true);
    }

    /**
     * @param  array<int, mixed>  $header
     */
    private function headerError(ContractTemplate $template, array $header): ?string
    {
        $labels = $template->spreadsheetHeadings();
        $names = ['cliente', ...$template->fieldNames()];
        $actual = array_map(
            fn (mixed $value): string => trim((string) $value),
            array_slice($header, 0, count($labels)),
        );

        foreach ($labels as $index => $label) {
            $value = $actual[$index] ?? '';

            if ($value !== $label && $value !== $names[$index]) {
                return 'La primera fila debe tener estas columnas: '.implode(', ', $labels).'.';
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<string, string>
     */
    private function rowValues(ContractTemplate $template, array $row): array
    {
        $columns = ['cliente', ...$template->fieldNames()];
        $values = [];

        foreach ($columns as $index => $column) {
            $values[$column] = trim((string) ($row[$index] ?? ''));
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $values
     * @return list<string>
     */
    private function validateRow(ContractTemplate $template, array $values): array
    {
        $errors = [];

        if ($values['cliente'] === '') {
            $errors[] = 'Falta el nombre del cliente.';
        } elseif (mb_strlen($values['cliente']) > 255) {
            $errors[] = 'El nombre del cliente es demasiado largo.';
        }

        foreach ($template->fields as $field) {
            $value = $values[$field['name']] ?? '';
            $label = $field['label'];

            if ($value === '') {
                $errors[] = 'Falta '.$label.'.';
            } elseif (mb_strlen($value) > 1000) {
                $errors[] = $label.' es demasiado largo.';
            } elseif (GenderField::isGender($field) && GenderField::resolve($field, $value) === null) {
                $errors[] = GenderField::invalidMessage($field);
            }
        }

        return $errors;
    }
}
