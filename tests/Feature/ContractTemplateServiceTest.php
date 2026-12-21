<?php

namespace Tests\Feature;

use App\Enums\FieldType;
use App\Exceptions\InvalidContractTemplateException;
use App\Services\ContractTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class ContractTemplateServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_detects_placeholders_and_infers_field_types(): void
    {
        $path = DocxFile::make([
            'Cliente: ${client_name}',
            'Inicio: ${start_date}',
            'Renta: ${monthly_rent}',
            'Depósito: ${deposit_amount}',
        ]);

        $inspection = app(ContractTemplateService::class)->inspect($path);

        $this->assertSame(
            ['client_name', 'start_date', 'monthly_rent', 'deposit_amount'],
            $inspection->placeholders,
        );
        $this->assertSame(FieldType::Text, $inspection->fields[0]['type']);
        $this->assertSame(FieldType::Date, $inspection->fields[1]['type']);
        $this->assertSame(FieldType::Currency, $inspection->fields[2]['type']);
        $this->assertSame(FieldType::Currency, $inspection->fields[3]['type']);
        $this->assertFalse($inspection->hasSplitPlaceholders());

        unlink($path);
    }

    public function test_it_detects_placeholders_split_by_word(): void
    {
        $path = DocxFile::withSplitPlaceholder();

        $inspection = app(ContractTemplateService::class)->inspect($path);

        $this->assertContains('client_name', $inspection->placeholders);
        $this->assertSame(['client_name'], $inspection->splitPlaceholders);
        $this->assertTrue($inspection->hasSplitPlaceholders());

        unlink($path);
    }

    public function test_it_stores_the_template_privately_and_repairs_split_placeholders(): void
    {
        Storage::fake('local');

        $path = DocxFile::withSplitPlaceholder();
        $file = new UploadedFile($path, 'contrato.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $result = app(ContractTemplateService::class)->store($file, 'Arrendamiento');
        $template = $result['template'];

        $this->assertSame('Arrendamiento', $template->name);
        $this->assertSame(['client_name', 'start_date'], $template->fieldNames());
        $this->assertTrue($result['inspection']->hasSplitPlaceholders());
        Storage::disk('local')->assertExists($template->file_path);
        $this->assertStringStartsWith('templates/', $template->file_path);

        $stored = Storage::disk('local')->path($template->file_path);
        $zip = new ZipArchive;
        $zip->open($stored);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('${client_name}', $xml);

        unlink($path);
    }

    public function test_it_rejects_templates_without_placeholders(): void
    {
        $path = DocxFile::make(['Contrato sin marcadores']);

        $this->expectException(InvalidContractTemplateException::class);

        try {
            app(ContractTemplateService::class)->inspect($path);
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_incomplete_placeholders(): void
    {
        $path = DocxFile::make(['Cliente: ${client_name']);

        $this->expectException(InvalidContractTemplateException::class);

        try {
            app(ContractTemplateService::class)->inspect($path);
        } finally {
            unlink($path);
        }
    }
}
