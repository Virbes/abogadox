<?php

namespace App\Services;

use App\Exceptions\InvalidContractTemplateException;
use App\Support\HighlightCandidate;
use App\Support\HighlightedTemplate;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

class YellowHighlightDetector
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const PLACEHOLDER_PATTERN = '/\$\{([a-z][a-z0-9_]*)\}/';

    public function detect(string $path): HighlightedTemplate
    {
        $parts = $this->readXmlParts($path);
        $grouped = [];
        $preview = [];
        $plainText = '';

        foreach ($parts as $partName => $xml) {
            $parsed = $this->parsePart($partName, $xml);
            $plainText .= $parsed['text'];

            foreach ($parsed['groups'] as $group) {
                $grouped[$group['text']][] = $group;
            }

            if ($partName === 'word/document.xml' || $parsed['has_highlights']) {
                $preview[] = [
                    'part' => $partName,
                    'paragraphs' => $parsed['preview'],
                ];
            }
        }

        $candidates = [];

        foreach ($grouped as $text => $groups) {
            $locations = [];

            foreach ($groups as $group) {
                $locations[] = [
                    'part' => $group['part'],
                    'paragraph' => $group['paragraph'],
                    'runs' => $group['runs'],
                ];
            }

            $candidates[] = new HighlightCandidate(
                id: sha1($text),
                text: $text,
                occurrences: count($locations),
                locations: $locations,
            );
        }

        return new HighlightedTemplate(
            candidates: $candidates,
            placeholders: $this->extractPlaceholders($plainText),
            preview: $preview,
        );
    }

    /**
     * @return array<string, string>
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

        $parts = ['word/document.xml' => $document];

        for ($index = 1; $zip->locateName("word/header{$index}.xml") !== false; $index++) {
            $header = $zip->getFromName("word/header{$index}.xml");

            if ($header !== false) {
                $parts["word/header{$index}.xml"] = $header;
            }
        }

        for ($index = 1; $zip->locateName("word/footer{$index}.xml") !== false; $index++) {
            $footer = $zip->getFromName("word/footer{$index}.xml");

            if ($footer !== false) {
                $parts["word/footer{$index}.xml"] = $footer;
            }
        }

        $zip->close();

        return $parts;
    }

    /**
     * @return array{
     *     text: string,
     *     has_highlights: bool,
     *     groups: list<array{part: string, paragraph: int, runs: list<int>, text: string}>,
     *     preview: list<array{segments: list<array{text: string, candidate_id: string|null}>}>
     * }
     */
    private function parsePart(string $partName, string $xml): array
    {
        $dom = $this->loadXml($xml);
        $xpath = $this->xpath($dom);
        $paragraphs = $xpath->query('//w:p');
        $groups = [];
        $preview = [];
        $text = '';
        $hasHighlights = false;
        $paragraphIndex = 0;

        if ($paragraphs === false) {
            return [
                'text' => '',
                'has_highlights' => false,
                'groups' => [],
                'preview' => [],
            ];
        }

        foreach ($paragraphs as $paragraph) {
            if (! $paragraph instanceof DOMElement) {
                continue;
            }

            $runs = $this->runs($xpath, $paragraph);
            $paragraphGroups = $this->groupsInParagraph($xpath, $runs);
            $segments = [];
            $plain = '';
            $runCursor = 0;

            foreach ($paragraphGroups as $group) {
                $hasHighlights = true;

                while ($runCursor < $group['runs'][0]) {
                    $runText = $this->runText($xpath, $runs[$runCursor]);
                    $plain .= $runText;
                    $this->appendSegment($segments, $runText, null);
                    $runCursor++;
                }

                $plain .= $group['text'];
                $this->appendSegment($segments, $group['text'], sha1($group['text']));
                $runCursor = $group['runs'][array_key_last($group['runs'])] + 1;

                $groups[] = [
                    'part' => $partName,
                    'paragraph' => $paragraphIndex,
                    'runs' => $group['runs'],
                    'text' => $group['text'],
                ];
            }

            while ($runCursor < count($runs)) {
                $runText = $this->runText($xpath, $runs[$runCursor]);
                $plain .= $runText;
                $this->appendSegment($segments, $runText, null);
                $runCursor++;
            }

            $text .= $plain;
            $preview[] = ['segments' => $segments];
            $paragraphIndex++;
        }

        return [
            'text' => $text,
            'has_highlights' => $hasHighlights,
            'groups' => $groups,
            'preview' => $preview,
        ];
    }

    /**
     * @param  list<DOMElement>  $runs
     * @return list<array{runs: list<int>, text: string, signature: string}>
     */
    private function groupsInParagraph(DOMXPath $xpath, array $runs): array
    {
        $groups = [];
        $current = null;

        foreach ($runs as $index => $run) {
            $text = $this->runText($xpath, $run);

            if (! $this->isYellow($xpath, $run) || $text === '') {
                if ($current !== null) {
                    $groups[] = $current;
                    $current = null;
                }

                continue;
            }

            $signature = $this->formatSignature($xpath, $run);

            if ($current !== null && $current['signature'] === $signature) {
                $current['text'] .= $text;
                $current['runs'][] = $index;

                continue;
            }

            if ($current !== null) {
                $groups[] = $current;
            }

            $current = [
                'runs' => [$index],
                'text' => $text,
                'signature' => $signature,
            ];
        }

        if ($current !== null) {
            $groups[] = $current;
        }

        return $groups;
    }

    /**
     * @param  list<array{text: string, candidate_id: string|null}>  $segments
     */
    private function appendSegment(array &$segments, string $text, ?string $candidateId): void
    {
        if ($text === '') {
            return;
        }

        $lastIndex = array_key_last($segments);

        if ($lastIndex !== null && $segments[$lastIndex]['candidate_id'] === $candidateId) {
            $segments[$lastIndex]['text'] .= $text;

            return;
        }

        $segments[] = [
            'text' => $text,
            'candidate_id' => $candidateId,
        ];
    }

    /**
     * @return list<DOMElement>
     */
    public function runs(DOMXPath $xpath, DOMElement $paragraph): array
    {
        $runs = [];

        foreach ($paragraph->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 'r') {
                $runs[] = $child;

                continue;
            }

            if (in_array($child->localName, ['hyperlink', 'ins', 'del', 'smartTag', 'sdt', 'customXml'], true)) {
                $nested = $xpath->query('.//w:r', $child);

                if ($nested === false) {
                    continue;
                }

                foreach ($nested as $run) {
                    if ($run instanceof DOMElement) {
                        $runs[] = $run;
                    }
                }
            }
        }

        return $runs;
    }

    public function runText(DOMXPath $xpath, DOMElement $run): string
    {
        $text = '';
        $nodes = $xpath->query('./w:t', $run);

        if ($nodes === false) {
            return '';
        }

        foreach ($nodes as $node) {
            if ($node instanceof DOMNode) {
                $text .= $node->textContent;
            }
        }

        return $text;
    }

    public function loadXml(string $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false) {
            throw new InvalidContractTemplateException('The file is not a valid .docx document.');
        }

        return $dom;
    }

    public function xpath(DOMDocument $dom): DOMXPath
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::WORD_NS);

        return $xpath;
    }

    private function isYellow(DOMXPath $xpath, DOMElement $run): bool
    {
        $highlights = $xpath->query('./w:rPr/w:highlight[@w:val="yellow"]', $run);

        return $highlights !== false && $highlights->length > 0;
    }

    private function formatSignature(DOMXPath $xpath, DOMElement $run): string
    {
        $rPr = $this->firstElement($xpath, './w:rPr', $run);
        $bold = $rPr instanceof DOMElement && $this->isOn($xpath, $rPr, 'b');
        $italic = $rPr instanceof DOMElement && $this->isOn($xpath, $rPr, 'i');
        $font = '';
        $size = '';

        if ($rPr instanceof DOMElement) {
            $fonts = $this->firstElement($xpath, './w:rFonts', $rPr);

            if ($fonts instanceof DOMElement) {
                $font = $this->attribute($fonts, 'ascii').'|'.$this->attribute($fonts, 'hAnsi').'|'.$this->attribute($fonts, 'cs');
            }

            $sz = $this->firstElement($xpath, './w:sz', $rPr);

            if ($sz instanceof DOMElement) {
                $size = $this->attribute($sz, 'val');
            }
        }

        return ($bold ? 'b' : '-').($italic ? 'i' : '-').'|'.$font.'|'.$size;
    }

    private function isOn(DOMXPath $xpath, DOMElement $rPr, string $tag): bool
    {
        $node = $this->firstElement($xpath, './w:'.$tag, $rPr);

        if (! $node instanceof DOMElement) {
            return false;
        }

        $value = strtolower($this->attribute($node, 'val'));

        return ! in_array($value, ['0', 'false', 'off'], true);
    }

    private function firstElement(DOMXPath $xpath, string $query, DOMElement $context): ?DOMElement
    {
        $nodes = $xpath->query($query, $context);

        if ($nodes === false) {
            return null;
        }

        $node = $nodes->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    private function attribute(DOMElement $element, string $name): string
    {
        $value = $element->getAttribute('w:'.$name);

        if ($value !== '') {
            return $value;
        }

        return $element->getAttributeNS(self::WORD_NS, $name);
    }

    /**
     * @return list<string>
     */
    private function extractPlaceholders(string $text): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $text, $matches);

        return array_values(array_unique($matches[1]));
    }
}
