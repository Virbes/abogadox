<?php

namespace Tests\Feature;

use App\Models\ContractTemplate;
use App\Models\User;
use App\Services\ContractTemplateService;
use App\Services\PreparedTemplateWriter;
use App\Services\YellowHighlightDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;
use Tests\Support\DocxFile;
use Tests\TestCase;
use ZipArchive;

class YellowHighlightTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_joins_contiguous_yellow_runs_with_the_same_format(): void
    {
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'Flor ', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'de María', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'Calle 1', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
        ]);

        $detection = app(YellowHighlightDetector::class)->detect($path);
        $texts = array_map(fn ($candidate) => $candidate->text, $detection->candidates);

        $this->assertSame(['Flor de María', 'Calle 1'], $texts);

        unlink($path);
    }

    public function test_a_format_change_splits_the_candidate_and_identical_text_is_grouped(): void
    {
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'Flor de María', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'Calle 1', 'yellow' => true, 'italic' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
            [
                ['text' => '---- ', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'AL NORTE', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
            [
                ['text' => 'Flor de María', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
        ]);

        $detection = app(YellowHighlightDetector::class)->detect($path);
        $byText = [];

        foreach ($detection->candidates as $candidate) {
            $byText[$candidate->text] = $candidate;
        }

        $this->assertSame(2, $byText['Flor de María']->occurrences);
        $this->assertSame(1, $byText['Calle 1']->occurrences);
        $this->assertSame(1, $byText['---- ']->occurrences);
        $this->assertSame('fixed', $byText['---- ']->suggestedAction());
        $this->assertArrayHasKey('AL NORTE', $byText);
        $this->assertCount(4, $detection->candidates);

        unlink($path);
    }

    public function test_it_prepares_a_template_and_keeps_fixed_dashes(): void
    {
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'Flor ', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'de María', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
            [
                ['text' => '---- ', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
                ['text' => 'AL NORTE', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
        ]);

        $detector = app(YellowHighlightDetector::class);
        $detection = $detector->detect($path);
        $decisions = [];

        foreach ($detection->candidates as $candidate) {
            $decisions[$candidate->id] = match ($candidate->text) {
                'Flor de María' => ['action' => 'field', 'name' => 'buyer_name'],
                'AL NORTE' => ['action' => 'field', 'name' => 'north_label'],
                default => ['action' => 'fixed', 'name' => null],
            };
        }

        $prepared = tempnam(sys_get_temp_dir(), 'prep').'.docx';
        app(PreparedTemplateWriter::class)->write(
            $path,
            $prepared,
            $detection->candidateArrays(),
            $decisions,
        );

        $zip = new ZipArchive;
        $zip->open($prepared);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertStringContainsString('${buyer_name}', $xml);
        $this->assertStringContainsString('${north_label}', $xml);
        $this->assertStringContainsString('---- ', $xml);
        $this->assertStringNotContainsString('w:highlight', $xml);
        $this->assertStringNotContainsString('yellow', $xml);
        $this->assertStringContainsString('<w:b/>', $xml);

        $processor = new TemplateProcessor($prepared);
        $processor->setValue('buyer_name', 'Ana Pérez');
        $filled = tempnam(sys_get_temp_dir(), 'fill').'.docx';
        $processor->saveAs($filled);

        $zip->open($filled);
        $filledXml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse($filledXml);
        $this->assertStringContainsString('Ana Pérez', $filledXml);
        $this->assertStringContainsString('---- ', $filledXml);

        unlink($path);
        unlink($prepared);
        unlink($filled);
    }

    public function test_the_sample_contract_groups_the_buyer_name_and_boundary_labels(): void
    {
        $path = base_path('FLOR D MZ9 LT15.docx');

        if (! is_file($path)) {
            $this->markTestSkipped('The sample contract is not in the project.');
        }

        $detection = app(YellowHighlightDetector::class)->detect($path);
        $byText = [];

        foreach ($detection->candidates as $candidate) {
            $byText[$candidate->text] = $candidate;
        }

        $this->assertArrayHasKey('Flor de María Altuzar Roman', $byText);
        $this->assertSame(2, $byText['Flor de María Altuzar Roman']->occurrences);
        $this->assertArrayHasKey('AL NORTE', $byText);
        $this->assertArrayHasKey('AL SUR', $byText);
        $this->assertArrayHasKey('AL ORIENTE', $byText);
        $this->assertArrayHasKey('AL PONIENTE', $byText);
        $this->assertSame(3, $byText['---- ']->occurrences);

        $address = array_values(array_filter(
            array_keys($byText),
            fn (string $text): bool => str_starts_with($text, 'Calle California'),
        ));
        $this->assertNotEmpty($address);
    }

    public function test_lawyer_can_review_a_highlighted_template_and_save_it(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $path = DocxFile::withHighlightedRuns([
            [
                ['text' => 'Comprador: ', 'yellow' => false],
                ['text' => 'Flor de María', 'yellow' => true, 'bold' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
            [
                ['text' => '---- ', 'yellow' => true, 'font' => 'Verdana', 'size' => '24'],
            ],
        ]);
        $file = new UploadedFile(
            $path,
            'contrato.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );

        $response = $this->actingAs($user)->post(route('templates.store'), [
            'name' => 'Transmisión',
            'file' => $file,
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/templates/review/', $response->headers->get('Location') ?? '');

        $draft = basename(parse_url($response->headers->get('Location') ?? '', PHP_URL_PATH) ?: '');
        $payload = app(ContractTemplateService::class)->draft($draft);
        $decisions = [];

        foreach ($payload['candidates'] as $candidate) {
            $decisions[$candidate['id']] = $candidate['text'] === 'Flor de María'
                ? ['action' => 'field', 'name' => 'buyer_name', 'label' => 'Nombre del adquirente']
                : ['action' => 'fixed'];
        }

        $this->actingAs($user)
            ->get(route('templates.review', $draft))
            ->assertOk();

        $confirm = $this->actingAs($user)
            ->post(route('templates.confirm', $draft), [
                'decisions' => $decisions,
            ]);

        $template = ContractTemplate::query()->first();
        $this->assertNotNull($template);
        $confirm->assertRedirect(route('templates.show', $template));
        $this->assertSame(['buyer_name'], $template->fieldNames());
        $this->assertSame('Nombre del adquirente', $template->fields[0]['label']);
        $this->assertSame('Flor de María', $template->fields[0]['sample_text']);
        $this->assertNotSame($template->file_path, $template->original_file_path);
        Storage::disk('local')->assertExists($template->file_path);
        Storage::disk('local')->assertExists($template->original_file_path);

        unlink($path);
    }
}
