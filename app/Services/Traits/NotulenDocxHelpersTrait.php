<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;

trait NotulenDocxHelpersTrait
{
    private function getCellByIndex(DOMXPath $xpath, DOMElement $row, int $index): ?DOMElement
    {
        $cells = $xpath->query('w:tc', $row);
        return $index < $cells->length ? $cells->item($index) : null;
    }

    private function setCellStrictText(DOMXPath $xpath, DOMDocument $dom, ?DOMElement $cell, string $text): void
    {
        if (!$cell) {
            return;
        }

        $pList = $xpath->query('w:p', $cell);
        if ($pList->length > 0) {
            $p = $pList->item(0);
            for ($i = 1; $i < $pList->length; $i++) {
                $cell->removeChild($pList->item($i));
            }
        } else {
            $p = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:p');
            $cell->appendChild($p);
        }

        $firstR = $xpath->query('w:r', $p)->item(0);
        $rPr = $firstR ? $xpath->query('w:rPr', $firstR)->item(0) : null;
        $rPrClone = $rPr ? $rPr->cloneNode(true) : null;

        foreach (iterator_to_array($xpath->query('w:r', $p)) as $r) {
            $p->removeChild($r);
        }

        $lines = explode("\n", $text);
        $r = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
        if ($rPrClone) {
            $r->appendChild($rPrClone);
        }

        foreach ($lines as $lIdx => $line) {
            if ($lIdx > 0) {
                $r->appendChild($dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:br'));
            }
            $t = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
            $t->setAttribute('xml:space', 'preserve');
            $t->nodeValue = $line;
            $r->appendChild($t);
        }
        $p->appendChild($r);
    }

    private function insertSignerTte($zip, DOMDocument $dom, DOMXPath $xpath, $target, string $nip, string $nama): bool
    {
        $path = $this->resolveTtePath($nip, $nama);
        if ($path === null) {
            return false;
        }
        $imgPara = $this->tteImageParagraph($dom, 'center');
        if ($this->insertTteImage($zip, $dom, $xpath, $imgPara, $path, 200)) {
            $target->parentNode->insertBefore($imgPara, $target);
            $target->parentNode->removeChild($target);
            return true;
        }

        return false;
    }

    private function appendNipLine(DOMDocument $dom, DOMXPath $xpath, $namePara, string $nip): void
    {
        $nip = trim($nip);
        if ($nip === '') {
            return;
        }
        $current = $namePara->textContent;
        $clone = $namePara->cloneNode(true);
        $this->replaceTextInNodeStrict($xpath, $clone, $current, 'NIP. ' . $nip);
        $namePara->parentNode->insertBefore($clone, $namePara->nextSibling);
    }

    private function replaceTextInNodeStrict(DOMXPath $xpath, DOMElement $node, string $search, string $replace): void
    {
        $found = false;
        foreach ($xpath->query('.//w:t', $node) as $t) {
            if (str_contains($t->nodeValue, $search)) {
                $t->nodeValue = str_replace($search, $replace, $t->nodeValue);
                $found = true;
            }
        }

        if (!$found && str_contains($node->textContent, $search)) {
            $this->replaceChunkedRunText($xpath, $node, $search, $replace);
        }
    }

    private function replaceChunkedRunText(DOMXPath $xpath, DOMElement $node, string $search, string $replace): void
    {
        $runs = $xpath->query('.//w:r', $node);
        if ($runs->length === 0) {
            return;
        }
        $firstRun = $runs->item(0);
        $rPr = $xpath->query('w:rPr', $firstRun)->item(0);
        $rPrClone = $rPr ? $rPr->cloneNode(true) : null;
        $fullText = str_replace($search, $replace, $node->textContent);

        foreach (iterator_to_array($runs) as $r) {
            $node->removeChild($r);
        }

        $newR = $node->ownerDocument->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
        if ($rPrClone) {
            $newR->appendChild($rPrClone);
        }
        $newT = $node->ownerDocument->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
        $newT->setAttribute('xml:space', 'preserve');
        $newT->nodeValue = $fullText;
        $newR->appendChild($newT);
        $node->appendChild($newR);
    }

    private function clearTableRowsFromIndex(DOMElement $table, DOMNodeList $rows, int $startIndex): void
    {
        for ($i = $rows->length - 1; $i >= $startIndex; $i--) {
            $table->removeChild($rows->item($i));
        }
    }
}
