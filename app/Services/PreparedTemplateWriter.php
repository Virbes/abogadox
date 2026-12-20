<?php

namespace App\Services;

use App\Exceptions\InvalidContractTemplateException;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

class PreparedTemplateWriter
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const XML_NS = 'http://www.w3.org/XML/1998/namespace';

    public function __construct(private YellowHighlightDetector $detector) {}

    /**
     * @param  list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>  $candidates
     * @param  array<string, array{action: string, name?: string|null}>  $decisions
     */
    public function write(string $sourcePath, string $destinationPath, array $candidates, array $decisions): void
    {
        if (! copy($sourcePath, $destinationPath)) {
            throw new InvalidContractTemplateException('The prepared template could not be written.');
        }

        $zip = new ZipArchive;

        if ($zip->open($destinationPath) !== true) {
            throw new InvalidContractTemplateException('The file is not a valid .docx document.');
        }

        $byPart = [];

        foreach ($candidates as $candidate) {
            $decision = $decisions[$candidate['id']] ?? ['action' => 'ignore'];

            if ($decision['action'] === 'ignore') {
                continue;
            }

            foreach ($candidate['locations'] as $location) {
                $byPart[$location['part']][] = [
                    'paragraph' => $location['paragraph'],
                    'runs' => $location['runs'],
                    'action' => $decision['action'],
                    'name' => $decision['name'] ?? null,
                    'text' => $candidate['text'],
                ];
            }
        }

        foreach ($byPart as $partName => $replacements) {
            $xml = $zip->getFromName($partName);

            if ($xml === false) {
                $zip->close();

                throw new InvalidContractTemplateException('The file is not a valid .docx document.');
            }

            $zip->addFromString(
                $partName,
                $this->clearParagraphMarkHighlights($this->applyReplacements($xml, $replacements)),
            );
        }

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $partName = $zip->getNameIndex($index);

            if ($partName === false || isset($byPart[$partName]) || ! preg_match('#^word/(document|header\d+|footer\d+)\.xml$#', $partName)) {
                continue;
            }

            $xml = $zip->getFromName($partName);

            if ($xml !== false) {
                $zip->addFromString($partName, $this->clearParagraphMarkHighlights($xml));
            }
        }

        $zip->close();
    }

    private function clearParagraphMarkHighlights(string $xml): string
    {
        $dom = $this->detector->loadXml($xml);
        $xpath = $this->detector->xpath($dom);
        $highlights = $xpath->query('//w:pPr//w:highlight');

        if ($highlights !== false) {
            foreach ($highlights as $highlight) {
                if ($highlight instanceof DOMNode) {
                    $highlight->parentNode?->removeChild($highlight);
                }
            }
        }

        $saved = $dom->saveXML();

        if ($saved === false) {
            throw new InvalidContractTemplateException('The prepared template could not be written.');
        }

        return $saved;
    }

    /**
     * @param  list<array{paragraph: int, runs: list<int>, action: string, name: string|null, text: string}>  $replacements
     */
    private function applyReplacements(string $xml, array $replacements): string
    {
        $dom = $this->detector->loadXml($xml);
        $xpath = $this->detector->xpath($dom);
        $paragraphs = $xpath->query('//w:p');

        if ($paragraphs === false) {
            throw new InvalidContractTemplateException('The file is not a valid .docx document.');
        }

        $paragraphNodes = [];

        foreach ($paragraphs as $paragraph) {
            if ($paragraph instanceof DOMElement) {
                $paragraphNodes[] = $paragraph;
            }
        }

        usort(
            $replacements,
            fn (array $left, array $right): int => [$right['paragraph'], $right['runs'][0]] <=> [$left['paragraph'], $left['runs'][0]],
        );

        foreach ($replacements as $replacement) {
            $paragraph = $paragraphNodes[$replacement['paragraph']] ?? null;

            if (! $paragraph instanceof DOMElement) {
                throw new InvalidContractTemplateException('The highlighted text could not be replaced.');
            }

            $runs = $this->detector->runs($xpath, $paragraph);
            $nodes = [];

            foreach ($replacement['runs'] as $runIndex) {
                $run = $runs[$runIndex] ?? null;

                if (! $run instanceof DOMElement) {
                    throw new InvalidContractTemplateException('The highlighted text could not be replaced.');
                }

                $nodes[] = $run;
            }

            $text = $replacement['action'] === 'field'
                ? '${'.$replacement['name'].'}'
                : $replacement['text'];

            $this->replaceRuns($xpath, $nodes, $text);
        }

        $saved = $dom->saveXML();

        if ($saved === false) {
            throw new InvalidContractTemplateException('The prepared template could not be written.');
        }

        return $saved;
    }

    /**
     * @param  list<DOMElement>  $runs
     */
    private function replaceRuns(DOMXPath $xpath, array $runs, string $text): void
    {
        $first = $runs[0];
        $this->removeHighlight($xpath, $first);
        $this->setRunText($xpath, $first, $text);

        foreach (array_slice($runs, 1) as $run) {
            $run->parentNode?->removeChild($run);
        }
    }

    private function removeHighlight(DOMXPath $xpath, DOMElement $run): void
    {
        $highlights = $xpath->query('./w:rPr/w:highlight', $run);

        if ($highlights === false) {
            return;
        }

        foreach ($highlights as $highlight) {
            if ($highlight instanceof DOMNode) {
                $highlight->parentNode?->removeChild($highlight);
            }
        }
    }

    private function setRunText(DOMXPath $xpath, DOMElement $run, string $text): void
    {
        $textNodes = $xpath->query('./w:t', $run);
        $firstText = $textNodes !== false ? $textNodes->item(0) : null;

        if (! $firstText instanceof DOMElement) {
            $firstText = $run->ownerDocument?->createElementNS(self::WORD_NS, 'w:t');

            if (! $firstText instanceof DOMElement) {
                throw new InvalidContractTemplateException('The highlighted text could not be replaced.');
            }

            $run->appendChild($firstText);
        }

        $firstText->textContent = $text;

        if (preg_match('/^\s|\s$/u', $text) === 1) {
            $firstText->setAttributeNS(self::XML_NS, 'xml:space', 'preserve');
        }

        if ($textNodes !== false) {
            foreach ($textNodes as $index => $node) {
                if ($index > 0 && $node instanceof DOMNode) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }
    }
}
