<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMXPath;

trait EvaluasiKepatuhanDocxHelpersTrait
{
    private function setNameParagraph(DOMDocument $dom, DOMXPath $xpath, $p, string $text): void
    {
        $runs = $xpath->query('w:r', $p);
        $firstRPr = $runs->length > 0 ? $xpath->query('w:rPr', $runs->item(0))->item(0) : null;
        foreach (iterator_to_array($p->childNodes) as $child) {
            if (in_array($child->nodeName, ['w:r', 'w:proofErr', 'w:bookmarkStart', 'w:bookmarkEnd'], true)) {
                $p->removeChild($child);
            }
        }
        $r = $dom->createElementNS(self::W, 'w:r');
        if ($firstRPr) {
            $r->appendChild($firstRPr);
        }
        $t = $dom->createElementNS(self::W, 'w:t');
        $t->appendChild($dom->createTextNode($text));
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $r->appendChild($t);
        $p->appendChild($r);
    }

    private function xpath(DOMDocument $dom): DOMXPath
    {
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::W);
        return $xp;
    }

    private function fillSignatureLine(DOMDocument $dom, DOMXPath $xpath, string $label, string $value): void
    {
        if ($value === '') {
            return;
        }
        $pattern = '/^' . preg_quote($label, '/') . '\s*:\s*$/u';
        foreach ($xpath->query('//w:p') as $p) {
            $text = trim(preg_replace('/\s+/u', ' ', $p->textContent));
            if (!preg_match($pattern, $text)) {
                continue;
            }
            $tNodes = $xpath->query('.//w:t', $p);
            if ($tNodes->length > 0) {
                $last = $tNodes->item($tNodes->length - 1);
                $last->nodeValue = rtrim($last->nodeValue) . ' ' . $value;
                $last->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }
            return;
        }
    }

    private function writeCellText(DOMDocument $dom, DOMXPath $xpath, $cell, string $text, ?string $align = null): void
    {
        $paragraphs = $xpath->query('w:p', $cell);
        if ($paragraphs->length === 0) {
            return;
        }
        $p = $paragraphs->item(0);
        $rPr = $this->extractCellRunProperties($xpath, $p);

        foreach (iterator_to_array($xpath->query('w:r', $p)) as $run) {
            $p->removeChild($run);
        }

        if ($align) {
            $this->applyParagraphAlignment($dom, $xpath, $p, $align);
        }

        $run = $dom->createElementNS(self::W, 'w:r');
        if ($rPr) {
            $run->appendChild($rPr);
        }

        foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
            if ($i > 0) {
                $run->appendChild($dom->createElementNS(self::W, 'w:br'));
            }
            $t = $dom->createElementNS(self::W, 'w:t');
            $t->appendChild($dom->createTextNode($line));
            $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $run->appendChild($t);
        }
        $p->appendChild($run);
    }

    private function extractCellRunProperties(DOMXPath $xpath, $p)
    {
        $existing = $xpath->query('w:r[1]/w:rPr', $p)->item(0) ?? $xpath->query('w:pPr/w:rPr', $p)->item(0);
        return $existing ? $existing->cloneNode(true) : null;
    }

    private function applyParagraphAlignment(DOMDocument $dom, DOMXPath $xpath, $p, string $align): void
    {
        $pPr = $xpath->query('w:pPr', $p)->item(0);
        if (!$pPr) {
            $pPr = $dom->createElementNS(self::W, 'w:pPr');
            $p->insertBefore($pPr, $p->firstChild);
        }
        $jc = $xpath->query('w:jc', $pPr)->item(0);
        if (!$jc) {
            $jc = $dom->createElementNS(self::W, 'w:jc');
            $paraRPrNode = $xpath->query('w:rPr', $pPr)->item(0);
            $paraRPrNode ? $pPr->insertBefore($jc, $paraRPrNode) : $pPr->appendChild($jc);
        }
        $jc->setAttributeNS(self::W, 'w:val', $align);
    }

    private function fillKopTable(DOMDocument $dom, DOMXPath $xpath, $table, array $values): void
    {
        $rows = $xpath->query('w:tr', $table);
        foreach ($values as $rowIdx => $val) {
            if ($val === null || trim((string) $val) === '' || $rows->length <= $rowIdx) {
                continue;
            }
            $cells = $xpath->query('w:tc', $rows->item($rowIdx));
            if ($cells->length > 4) {
                $this->writeCellText($dom, $xpath, $cells->item(4), trim((string) $val));
            }
        }
    }

    private function padCell(DOMDocument $dom, DOMXPath $xpath, $cell): void
    {
        $tcPr = $xpath->query('w:tcPr', $cell)->item(0);
        if (!$tcPr) {
            $tcPr = $dom->createElementNS(self::W, 'w:tcPr');
            $cell->insertBefore($tcPr, $cell->firstChild);
        }
        foreach (iterator_to_array($xpath->query('w:tcMar|w:vAlign', $tcPr)) as $old) {
            $tcPr->removeChild($old);
        }
        $mar = $dom->createElementNS(self::W, 'w:tcMar');
        foreach (['top' => 70, 'left' => 100, 'bottom' => 70, 'right' => 100] as $side => $w) {
            $e = $dom->createElementNS(self::W, 'w:' . $side);
            $e->setAttributeNS(self::W, 'w:w', (string) $w);
            $e->setAttributeNS(self::W, 'w:type', 'dxa');
            $mar->appendChild($e);
        }
        $tcPr->appendChild($mar);
        $va = $dom->createElementNS(self::W, 'w:vAlign');
        $va->setAttributeNS(self::W, 'w:val', 'top');
        $tcPr->appendChild($va);
    }

    private function preventRowSplit(DOMDocument $dom, DOMXPath $xpath, $row): void
    {
        $trPr = $xpath->query('w:trPr', $row)->item(0);
        if (!$trPr) {
            $trPr = $dom->createElementNS(self::W, 'w:trPr');
            $first = $this->findFirstNonTblPrEx($row);
            $first ? $row->insertBefore($trPr, $first) : $row->appendChild($trPr);
        }
        if (!$xpath->query('w:cantSplit', $trPr)->length) {
            $trPr->insertBefore($dom->createElementNS(self::W, 'w:cantSplit'), $trPr->firstChild);
        }
    }

    private function findFirstNonTblPrEx($row)
    {
        foreach ($row->childNodes as $child) {
            if ($child->nodeName !== 'w:tblPrEx') {
                return $child;
            }
        }
        return null;
    }
}
