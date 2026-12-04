<?php

namespace App\Services\Smki\Concerns;

use App\Services\TteResolverService;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;
use ZipArchive;

trait TindakanPerbaikanDocxHelpersTrait
{
    private function appendValue(DOMDocument $dom, DOMXPath $xpath, DOMNode $paragraph, $value): void
    {
        if ($value !== null && $value !== '') {
            $this->appendRun($dom, $xpath, $paragraph, ' ' . $value);
        }
    }

    private function writeParagraph(DOMDocument $dom, DOMXPath $xpath, ?DOMNode $paragraph, $value): void
    {
        if (!$paragraph instanceof DOMElement) {
            throw new RuntimeException('Sel isian pada template FR-009 tidak valid.');
        }
        $properties = $xpath->query('w:r/w:rPr', $paragraph)->item(0)
            ?? $xpath->query('w:pPr/w:rPr', $paragraph)->item(0);
        $properties = $properties?->cloneNode(true);
        foreach (iterator_to_array($paragraph->childNodes) as $node) {
            if ($node->localName !== 'pPr') {
                $paragraph->removeChild($node);
            }
        }
        $this->appendRun($dom, $xpath, $paragraph, (string) ($value ?? ''), $properties);
    }

    private function appendRun(DOMDocument $dom, DOMXPath $xpath, DOMNode $paragraph, string $value, ?DOMNode $properties = null): void
    {
        $properties ??= $xpath->query('w:r[last()]/w:rPr', $paragraph)->item(0)
            ?? $xpath->query('w:pPr/w:rPr', $paragraph)->item(0);
        $run = $dom->createElementNS(self::W, 'w:r');
        if ($properties) {
            $run->appendChild($properties->cloneNode(true));
        }
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
        foreach (preg_split('/\r\n|\r|\n/', $value) as $index => $line) {
            if ($index > 0) {
                $run->appendChild($dom->createElementNS(self::W, 'w:br'));
            }
            $text = $dom->createElementNS(self::W, 'w:t');
            $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $text->appendChild($dom->createTextNode($line));
            $run->appendChild($text);
        }
        $paragraph->appendChild($run);
    }

    private function updatePageCount(ZipArchive $zip): void
    {
        $this->updateFooterNumPages($zip);
        $this->updateSettingsFields($zip);
    }

    private function updateFooterNumPages(ZipArchive $zip): void
    {
        $footer = $zip->getFromName('word/footer1.xml');
        if ($footer === false) {
            return;
        }
        $dom = $this->parseXml($footer);
        $xpath = $this->xpath($dom);
        foreach ($xpath->query('//w:t') as $text) {
            if ($text->textContent !== ' of 1') {
                continue;
            }
            $text->nodeValue = ' of ';
            $run = $text->parentNode;
            $field = $dom->createElementNS(self::W, 'w:fldSimple');
            $field->setAttributeNS(self::W, 'w:instr', ' NUMPAGES ');
            $result = $run->cloneNode(true);
            $xpath->query('w:t', $result)->item(0)->nodeValue = '1';
            $field->appendChild($result);
            $run->parentNode->appendChild($field);
            break;
        }
        if (!$zip->addFromString('word/footer1.xml', $dom->saveXML())) {
            throw new RuntimeException('Gagal menyimpan footer DOCX.');
        }
    }

    private function updateSettingsFields(ZipArchive $zip): void
    {
        $settings = $zip->getFromName('word/settings.xml');
        if ($settings === false) {
            return;
        }
        $dom = $this->parseXml($settings);
        $xpath = $this->xpath($dom);
        $update = $xpath->query('/w:settings/w:updateFields')->item(0);
        if (!$update) {
            $update = $dom->createElementNS(self::W, 'w:updateFields');
            $next = $xpath->query('/w:settings/w:footnotePr | /w:settings/w:endnotePr | /w:settings/w:compat')->item(0);
            $next ? $dom->documentElement->insertBefore($update, $next) : $dom->documentElement->appendChild($update);
        }
        $update->setAttributeNS(self::W, 'w:val', 'true');
        if (!$zip->addFromString('word/settings.xml', $dom->saveXML())) {
            throw new RuntimeException('Gagal menyimpan pengaturan DOCX.');
        }
    }

    private function formatDate($date): string
    {
        return $date ? Carbon::parse($date)->locale('id')->translatedFormat('j F Y') : '';
    }

    private function parseXml(string|false $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        if (!$xml || !$dom->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Bagian XML template FR-009 tidak valid.');
        }
        return $dom;
    }

    private function xpath(DOMDocument $dom): DOMXPath
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        return $xpath;
    }

    private function fillSignatureBlock(ZipArchive $zip, DOMDocument $dom, DOMXPath $xpath, DOMElement $cell, string $signerName): void
    {
        $paras = $xpath->query('w:p', $cell);
        $signerName = trim($signerName);

        if ($signerName === '') {
            $this->writeSignerFallback($dom, $xpath, $paras, '-');
            return;
        }

        $path = app(TteResolverService::class)->imagePath('', $signerName);
        if ($path === null) {
            $this->writeSignerFallback($dom, $xpath, $paras, $signerName);
            return;
        }

        $this->renderSignerImageOrFallback($zip, $dom, $xpath, $cell, $paras, $path, $signerName);
    }

    private function renderSignerImageOrFallback(ZipArchive $zip, DOMDocument $dom, DOMXPath $xpath, DOMElement $cell, $paras, string $path, string $signerName): void
    {
        $targetP = $paras->length > 1 ? $paras->item(1) : $cell->appendChild($dom->createElementNS(self::W, 'w:p'));
        while ($targetP->firstChild) {
            $targetP->removeChild($targetP->firstChild);
        }

        $pPr = $dom->createElementNS(self::W, 'w:pPr');
        $jc = $dom->createElementNS(self::W, 'w:jc');
        $jc->setAttributeNS(self::W, 'w:val', 'center');
        $pPr->appendChild($jc);
        $targetP->appendChild($pPr);

        if (!$this->insertImageIntoParagraph($zip, $dom, $xpath, $targetP, $path, 250)) {
            $this->writeSignerFallback($dom, $xpath, $paras, $signerName);
            return;
        }

        $this->writeSignerFallback($dom, $xpath, $paras, '');
        if ($paras->length > 2 && $paras->item(2) !== $targetP) {
            $this->writeParagraph($dom, $xpath, $paras->item(2), '');
        }
    }

    private function writeSignerFallback(DOMDocument $dom, DOMXPath $xpath, $paras, string $text): void
    {
        if ($paras->length > 3) {
            $this->writeParagraph($dom, $xpath, $paras->item(3), $text);
        }
    }
}
