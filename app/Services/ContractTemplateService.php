<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Exceptions\InvalidContractTemplateException;
use App\Models\ContractTemplate;
use App\Support\HighlightedTemplate;
use App\Support\TemplateInspection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Exception\Exception as PhpWordException;
use PhpOffice\PhpWord\TemplateProcessor;
use ZipArchive;

class ContractTemplateService
{
    private const PLACEHOLDER_PATTERN = '/\$\{([a-z][a-z0-9_]*)\}/';

    public function __construct(
        private YellowHighlightDetector $detector,
        private PreparedTemplateWriter $writer,
    ) {}

    public function inspect(string $path): TemplateInspection
    {
        $parts = $this->readXmlParts($path);
        $rawXml = implode('', $parts);
        $text = $this->extractText($parts);

        $placeholders = $this->extractPlaceholders($text);
        $invalidFragments = $this->invalidFragments($text);

        if ($invalidFragments !== []) {
            throw new InvalidContractTemplateException(
                'The template contains invalid or incomplete placeholders: '.implode(', ', $invalidFragments)
            );
        }

        if ($placeholders === []) {
            throw new InvalidContractTemplateException(
                'The template does not contain any placeholders in the form ${placeholder_name}.'
            );
        }

        $splitPlaceholders = array_values(array_filter(
            $placeholders,
            fn (string $name): bool => ! str_contains($rawXml, '${'.$name.'}'),
        ));

        return new TemplateInspection(
            placeholders: $placeholders,
            splitPlaceholders: $splitPlaceholders,
            fields: $this->fieldsFromPlaceholders($placeholders),
        );
    }

    public function detectHighlights(string $path): HighlightedTemplate
    {
        return $this->detector->detect($path);
    }

    /**
     * @return array{draft: string, detection: HighlightedTemplate}
     */
    public function startDraft(UploadedFile $file, string $name): array
    {
        $sourcePath = $file->getRealPath();

        if ($sourcePath === false) {
            throw new InvalidContractTemplateException('The uploaded template could not be read.');
        }

        $detection = $this->detector->detect($sourcePath);

        if (! $detection->hasHighlights()) {
            throw new InvalidContractTemplateException(
                'The template does not contain yellow highlighted fields.'
            );
        }

        $draft = (string) Str::uuid();
        $contents = file_get_contents($sourcePath);

        if ($contents === false) {
            throw new InvalidContractTemplateException('The uploaded template could not be read.');
        }

        Storage::disk('local')->put($this->draftDocxPath($draft), $contents);
        Storage::disk('local')->put($this->draftJsonPath($draft), json_encode([
            'name' => $name,
            'candidates' => $detection->candidateArrays(),
            'placeholders' => $detection->placeholders,
            'preview' => $detection->preview,
        ], JSON_THROW_ON_ERROR));

        return [
            'draft' => $draft,
            'detection' => $detection,
        ];
    }

    /**
     * @return array{
     *     name: string,
     *     candidates: list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>,
     *     placeholders: list<string>,
     *     preview: list<array{part: string, paragraphs: list<array{segments: list<array{text: string, candidate_id: string|null}>}>}>
     * }
     */
    public function draft(string $draft): array
    {
        $json = Storage::disk('local')->get($this->draftJsonPath($draft));

        if ($json === null || ! Storage::disk('local')->exists($this->draftDocxPath($draft))) {
            throw new InvalidContractTemplateException('The template draft was not found.');
        }

        /** @var array{name: string, candidates: list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>, placeholders: list<string>, preview: list<array{part: string, paragraphs: list<array{segments: list<array{text: string, candidate_id: string|null}>}>}>} $payload */
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }

    /**
     * @param  array<string, array{action: string, name?: string|null, label?: string|null}>  $decisions
     */
    public function confirmDraft(string $draft, array $decisions): ContractTemplate
    {
        $payload = $this->draft($draft);
        $sourcePath = Storage::disk('local')->path($this->draftDocxPath($draft));
        $normalized = $this->normalizeDecisions($payload['candidates'], $decisions, $payload['placeholders'] !== []);

        $preparedTemporary = tempnam(sys_get_temp_dir(), 'prep');

        if ($preparedTemporary === false) {
            throw new InvalidContractTemplateException('A temporary file could not be created for the template.');
        }

        $preparedPath = $preparedTemporary.'.docx';
        rename($preparedTemporary, $preparedPath);

        try {
            $this->writer->write($sourcePath, $preparedPath, $payload['candidates'], $normalized);
            $repairedPath = $this->repair($preparedPath);
        } finally {
            if (is_file($preparedPath)) {
                unlink($preparedPath);
            }
        }

        try {
            $inspection = $this->inspect($repairedPath);
        } catch (InvalidContractTemplateException $exception) {
            if (is_file($repairedPath)) {
                unlink($repairedPath);
            }

            throw $exception;
        }

        $originalStored = 'templates/originals/'.Str::uuid().'.docx';
        $preparedStored = 'templates/'.Str::uuid().'.docx';
        $originalContents = file_get_contents($sourcePath);
        $preparedStream = fopen($repairedPath, 'r');

        if ($originalContents === false || $preparedStream === false) {
            if (is_file($repairedPath)) {
                unlink($repairedPath);
            }

            throw new InvalidContractTemplateException('The prepared template could not be stored.');
        }

        Storage::disk('local')->put($originalStored, $originalContents);
        Storage::disk('local')->put($preparedStored, $preparedStream);
        fclose($preparedStream);
        unlink($repairedPath);

        $fields = [];

        foreach ($payload['candidates'] as $candidate) {
            $decision = $normalized[$candidate['id']];

            if ($decision['action'] !== 'field') {
                continue;
            }

            $fieldName = (string) $decision['name'];

            $fields[] = [
                'name' => $fieldName,
                'label' => $decision['label'] ?: str($fieldName)->replace('_', ' ')->headline()->toString(),
                'type' => 'text',
                'sample_text' => $candidate['text'],
            ];
        }

        foreach ($inspection->placeholders as $placeholder) {
            $alreadyNamed = array_filter(
                $fields,
                fn (array $field): bool => $field['name'] === $placeholder,
            );

            if ($alreadyNamed !== []) {
                continue;
            }

            $fields[] = [
                'name' => $placeholder,
                'label' => str($placeholder)->replace('_', ' ')->headline()->toString(),
                'type' => 'text',
                'sample_text' => null,
            ];
        }

        $template = ContractTemplate::query()->create([
            'name' => $payload['name'],
            'file_path' => $preparedStored,
            'original_file_path' => $originalStored,
            'fields' => $fields,
        ]);

        Storage::disk('local')->delete([
            $this->draftDocxPath($draft),
            $this->draftJsonPath($draft),
        ]);

        return $template;
    }

    /**
     * @return array{template: ContractTemplate, inspection: TemplateInspection}
     */
    public function store(UploadedFile $file, string $name): array
    {
        $sourcePath = $file->getRealPath();

        if ($sourcePath === false) {
            throw new InvalidContractTemplateException('The uploaded template could not be read.');
        }

        $inspection = $this->inspect($sourcePath);
        $storedPath = 'templates/'.Str::uuid().'.docx';
        $temporaryPath = $this->repair($sourcePath);

        try {
            $stream = fopen($temporaryPath, 'r');

            if ($stream === false) {
                throw new InvalidContractTemplateException('The repaired template could not be stored.');
            }

            Storage::disk('local')->put($storedPath, $stream);
            fclose($stream);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        $template = ContractTemplate::query()->create([
            'name' => $name,
            'file_path' => $storedPath,
            'original_file_path' => $storedPath,
            'fields' => array_map(
                fn (string $placeholder): array => [
                    'name' => $placeholder,
                    'label' => str($placeholder)->replace('_', ' ')->headline()->toString(),
                    'type' => 'text',
                    'sample_text' => null,
                ],
                $inspection->placeholders,
            ),
        ]);

        return [
            'template' => $template,
            'inspection' => $inspection,
        ];
    }

    /**
     * @param  list<string>  $placeholders
     * @return list<array{name: string, type: FieldType}>
     */
    public function fieldsFromPlaceholders(array $placeholders): array
    {
        return array_map(
            fn (string $name): array => [
                'name' => $name,
                'type' => FieldType::fromPlaceholder($name),
            ],
            $placeholders,
        );
    }

    /**
     * @return list<string>
     */
    private function readXmlParts(string $path): array
    {
        $zip = new ZipArchive;
        $opened = $zip->open($path);

        if ($opened !== true) {
            throw new InvalidContractTemplateException('The file is not a valid .docx document.');
        }

        $document = $zip->getFromName('word/document.xml');

        if ($document === false) {
            $zip->close();

            throw new InvalidContractTemplateException('The file is not a valid .docx document.');
        }

        $parts = [$document];

        for ($index = 1; $zip->locateName("word/header{$index}.xml") !== false; $index++) {
            $header = $zip->getFromName("word/header{$index}.xml");

            if ($header !== false) {
                $parts[] = $header;
            }
        }

        for ($index = 1; $zip->locateName("word/footer{$index}.xml") !== false; $index++) {
            $footer = $zip->getFromName("word/footer{$index}.xml");

            if ($footer !== false) {
                $parts[] = $footer;
            }
        }

        $zip->close();

        return $parts;
    }

    /**
     * @param  list<string>  $parts
     */
    private function extractText(array $parts): string
    {
        $text = '';

        foreach ($parts as $xml) {
            preg_match_all('/<w:t(?:\s[^>]*)?>(.*?)<\/w:t>/s', $xml, $matches);
            $text .= html_entity_decode(implode('', $matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function extractPlaceholders(string $text): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return list<string>
     */
    private function invalidFragments(string $text): array
    {
        $withoutValidPlaceholders = preg_replace(self::PLACEHOLDER_PATTERN, '', $text) ?? $text;

        preg_match_all('/\$\{[^}]*\}?/', $withoutValidPlaceholders, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * @param  list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>  $candidates
     * @param  array<string, array{action: string, name?: string|null, label?: string|null}>  $decisions
     * @return array<string, array{action: string, name: string|null, label: string|null}>
     */
    private function normalizeDecisions(array $candidates, array $decisions, bool $hasExistingPlaceholders): array
    {
        $normalized = [];
        $usedNames = [];

        foreach ($candidates as $candidate) {
            $decision = $decisions[$candidate['id']] ?? null;

            if ($decision === null) {
                throw new InvalidContractTemplateException('Every highlighted field must be reviewed.');
            }

            $action = $decision['action'];

            if (! in_array($action, ['field', 'fixed', 'ignore'], true)) {
                throw new InvalidContractTemplateException('Every highlighted field must be reviewed.');
            }

            $name = isset($decision['name']) ? trim((string) $decision['name']) : '';
            $label = isset($decision['label']) ? trim((string) $decision['label']) : '';

            if ($action === 'field') {
                if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
                    throw new InvalidContractTemplateException('Field names must use snake_case, for example buyer_name.');
                }

                if (isset($usedNames[$name])) {
                    throw new InvalidContractTemplateException('Field names must be unique.');
                }

                $usedNames[$name] = true;
            } else {
                $name = '';
                $label = '';
            }

            $normalized[$candidate['id']] = [
                'action' => $action,
                'name' => $name !== '' ? $name : null,
                'label' => $label !== '' ? $label : null,
            ];
        }

        $hasField = array_filter(
            $normalized,
            fn (array $decision): bool => $decision['action'] === 'field',
        );

        if ($hasField === [] && ! $hasExistingPlaceholders) {
            throw new InvalidContractTemplateException(
                'The template does not contain any placeholders in the form ${placeholder_name}.'
            );
        }

        return $normalized;
    }

    private function draftDocxPath(string $draft): string
    {
        return 'template-drafts/'.$draft.'.docx';
    }

    private function draftJsonPath(string $draft): string
    {
        return 'template-drafts/'.$draft.'.json';
    }

    private function repair(string $path): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'tpl');

        if ($temporaryPath === false) {
            throw new InvalidContractTemplateException('A temporary file could not be created for the template.');
        }

        $docxPath = $temporaryPath.'.docx';
        rename($temporaryPath, $docxPath);

        try {
            $processor = new TemplateProcessor($path);
            $processor->saveAs($docxPath);
        } catch (PhpWordException $exception) {
            if (is_file($docxPath)) {
                unlink($docxPath);
            }

            throw new InvalidContractTemplateException(
                'The template could not be processed: '.$exception->getMessage(),
                previous: $exception,
            );
        }

        return $docxPath;
    }
}
