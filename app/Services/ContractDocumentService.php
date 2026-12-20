<?php

namespace App\Services;

use App\Models\Contract;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class ContractDocumentService
{
    public function generate(Contract $contract): Contract
    {
        $contract->loadMissing('template');

        $templatePath = Storage::disk('local')->path($contract->template->file_path);

        if (! is_file($templatePath)) {
            throw new RuntimeException('The contract template file is missing.');
        }

        $processor = new TemplateProcessor($templatePath);
        $values = $contract->data ?? [];

        foreach ($contract->template->fieldNames() as $placeholder) {
            $value = $values[$placeholder] ?? '';
            $processor->setValue($placeholder, trim((string) $value));
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'ctr');

        if ($temporaryPath === false) {
            throw new RuntimeException('A temporary file could not be created for the contract.');
        }

        $docxPath = $temporaryPath.'.docx';
        rename($temporaryPath, $docxPath);
        $processor->saveAs($docxPath);

        $storedPath = 'contracts/'.Str::uuid().'.docx';
        $stream = fopen($docxPath, 'r');

        if ($stream === false) {
            unlink($docxPath);

            throw new RuntimeException('The generated contract could not be stored.');
        }

        if ($contract->generated_file_path) {
            Storage::disk('local')->delete($contract->generated_file_path);
        }

        Storage::disk('local')->put($storedPath, $stream);
        fclose($stream);
        unlink($docxPath);

        $contract->update([
            'generated_file_path' => $storedPath,
        ]);

        return $contract->refresh();
    }
}
