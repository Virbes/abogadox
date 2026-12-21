<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;

class ContractPdfConverter
{
    public function convert(string $docxPath): string
    {
        if (! is_file($docxPath)) {
            throw new RuntimeException('The contract document is missing.');
        }

        $workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pdf-'.bin2hex(random_bytes(8));

        if (! mkdir($workDir, 0700, true) && ! is_dir($workDir)) {
            throw new RuntimeException('A temporary directory could not be created for the PDF.');
        }

        $profileDir = $workDir.DIRECTORY_SEPARATOR.'profile';
        $sourcePath = $workDir.DIRECTORY_SEPARATOR.'contrato.docx';
        $generatedPdf = $workDir.DIRECTORY_SEPARATOR.'contrato.pdf';

        try {
            if (! mkdir($profileDir, 0700, true) && ! is_dir($profileDir)) {
                throw new RuntimeException('A LibreOffice profile directory could not be created.');
            }

            if (! copy($docxPath, $sourcePath)) {
                throw new RuntimeException('The contract document could not be prepared for PDF conversion.');
            }

            $this->runConversion($sourcePath, $workDir, $profileDir);

            if (! is_file($generatedPdf)) {
                throw new RuntimeException('The PDF file was not created.');
            }

            $temporaryPdf = tempnam(sys_get_temp_dir(), 'pdf');

            if ($temporaryPdf === false) {
                throw new RuntimeException('A temporary PDF file could not be created.');
            }

            $pdfPath = $temporaryPdf.'.pdf';
            rename($temporaryPdf, $pdfPath);

            if (! rename($generatedPdf, $pdfPath) && ! copy($generatedPdf, $pdfPath)) {
                @unlink($pdfPath);

                throw new RuntimeException('The PDF file could not be stored.');
            }

            return $pdfPath;
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    private function runConversion(string $sourcePath, string $workDir, string $profileDir): void
    {
        $binary = $this->binary();
        $profileUri = 'file://'.str_replace('\\', '/', $profileDir);

        $command = [
            $binary,
            '--headless',
            '--nologo',
            '--nofirststartwizard',
            '--norestore',
            '-env:UserInstallation='.$profileUri,
            '--convert-to',
            'pdf:writer_pdf_Export',
            '--outdir',
            $workDir,
            $sourcePath,
        ];

        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $environment = getenv();
        $environment['HOME'] = $workDir;
        $environment['SAL_USE_VCLPLUGIN'] = 'svp';

        $process = proc_open($command, $descriptor, $pipes, $workDir, $environment);

        if (! is_resource($process)) {
            throw new RuntimeException('LibreOffice could not be started.');
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new RuntimeException(trim('LibreOffice conversion failed. '.$stdout.' '.$stderr));
        }
    }

    private function binary(): string
    {
        $configuredBinary = config('contracts.libreoffice_binary', 'soffice');
        $configured = is_string($configuredBinary) ? $configuredBinary : 'soffice';

        foreach ([$configured, 'soffice', 'libreoffice'] as $candidate) {
            if ($candidate === '') {
                continue;
            }

            if (str_contains($candidate, '/') && is_executable($candidate)) {
                return $candidate;
            }

            $which = shell_exec('command -v '.escapeshellarg($candidate));
            $resolved = is_string($which) ? trim($which) : '';

            if ($resolved !== '' && is_executable($resolved)) {
                return $resolved;
            }
        }

        throw new RuntimeException('LibreOffice is not installed.');
    }
}
