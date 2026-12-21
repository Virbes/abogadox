<?php

namespace Tests\Support;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use ZipArchive;

class DocxFile
{
    /**
     * @param  list<string>  $paragraphs
     */
    public static function make(array $paragraphs): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx').'.docx';
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        foreach ($paragraphs as $paragraph) {
            $section->addText($paragraph);
        }

        IOFactory::createWriter($phpWord, 'Word2007')->save($path);

        return $path;
    }

    public static function withSplitPlaceholder(): string
    {
        $path = self::make(['Cliente: ${client_name}', 'Fecha: ${start_date}']);

        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('word/document.xml');

        if ($xml === false) {
            $zip->close();
            unlink($path);

            throw new \RuntimeException('Could not read the generated document.xml.');
        }

        $splitXml = str_replace(
            '${client_name}',
            '</w:t></w:r><w:r><w:t>${client_</w:t></w:r><w:r><w:t>name}</w:t></w:r><w:r><w:t>',
            $xml,
        );

        $zip->addFromString('word/document.xml', $splitXml);
        $zip->close();

        return $path;
    }

    /**
     * @param  list<list<array{text: string, yellow?: bool, bold?: bool, italic?: bool, font?: string, size?: string}>>  $paragraphs
     */
    public static function withHighlightedRuns(array $paragraphs): string
    {
        $path = self::make(['placeholder']);
        $body = '';

        foreach ($paragraphs as $runs) {
            $body .= '<w:p><w:pPr><w:rPr><w:highlight w:val="yellow"/></w:rPr></w:pPr>';

            foreach ($runs as $run) {
                $properties = '';

                if (($run['font'] ?? '') !== '') {
                    $font = htmlspecialchars($run['font'], ENT_XML1);
                    $properties .= '<w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'"/>';
                }

                if ($run['bold'] ?? false) {
                    $properties .= '<w:b/>';
                }

                if ($run['italic'] ?? false) {
                    $properties .= '<w:i/>';
                }

                if (($run['size'] ?? '') !== '') {
                    $properties .= '<w:sz w:val="'.htmlspecialchars($run['size'], ENT_XML1).'"/>';
                }

                if ($run['yellow'] ?? false) {
                    $properties .= '<w:highlight w:val="yellow"/>';
                }

                $text = htmlspecialchars($run['text'], ENT_XML1);
                $space = preg_match('/^\s|\s$/u', $run['text']) === 1 ? ' xml:space="preserve"' : '';
                $rPr = $properties !== '' ? '<w:rPr>'.$properties.'</w:rPr>' : '';
                $body .= '<w:r>'.$rPr.'<w:t'.$space.'>'.$text.'</w:t></w:r>';
            }

            $body .= '</w:p>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:xml="http://www.w3.org/XML/1998/namespace">'
            .'<w:body>'.$body.'<w:sectPr/></w:body></w:document>';

        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return $path;
    }
}
