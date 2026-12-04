<?php

namespace App\Services\Traits;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

trait LaporanAuditTahunanHelperTrait
{
    private function tanggalIndo($value): string
    {
        return $value ? Carbon::parse($value)->translatedFormat('d F Y') : '-';
    }

    private function text(DOMXPath $xp, DOMNode $n): string
    {
        $out = '';
        foreach ($xp->query('.//w:t', $n) as $t) {
            $out .= $t->nodeValue;
        }
        return trim($out);
    }

    private function cloneRun(DOMXPath $xp, DOMElement $p, bool $stripBold = false): ?DOMElement
    {
        $existing = $xp->query('./w:r', $p)->item(0);
        if (!$existing instanceof DOMElement) {
            return null;
        }
        $cloned = clone $existing;
        foreach ($xp->query('./w:t', $cloned) as $t) {
            $cloned->removeChild($t);
        }
        if ($stripBold) {
            foreach ($xp->query('./w:rPr/w:b | ./w:rPr/w:bCs', $cloned) as $b) {
                $b->parentNode->removeChild($b);
            }
        }
        return $cloned;
    }

    private function fillRun(DOMDocument $dom, DOMElement $run, string $text): void
    {
        $lines = preg_split("/\r\n|\n|\r/", $text);
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $run->appendChild($dom->createElementNS(self::W, 'w:br'));
            }
            $t = $dom->createElementNS(self::W, 'w:t', htmlspecialchars($line, ENT_XML1 | ENT_COMPAT, 'UTF-8'));
            $t->setAttribute('xml:space', 'preserve');
            $run->appendChild($t);
        }
    }

    private function setPText(DOMDocument $dom, DOMXPath $xp, DOMElement $p, string $text, ?DOMElement $tpl = null, bool $stripBold = false): void
    {
        $runTpl = $tpl ? clone $tpl : $this->cloneRun($xp, $p, $stripBold);
        foreach ($xp->query('./w:r', $p) as $r) {
            $p->removeChild($r);
        }
        if (!$runTpl) {
            $runTpl = $dom->createElementNS(self::W, 'w:r');
        }
        $this->fillRun($dom, $runTpl, $text);
        $p->appendChild($runTpl);
    }

    private function setLabelValue(DOMDocument $dom, DOMXPath $xp, DOMElement $p, string $label, string $value): void
    {
        $boldTpl = $this->cloneRun($xp, $p, false);
        $normTpl = $this->cloneRun($xp, $p, true);

        foreach ($xp->query('./w:r', $p) as $r) {
            $p->removeChild($r);
        }

        $r1 = $boldTpl ? clone $boldTpl : $dom->createElementNS(self::W, 'w:r');
        $this->fillRun($dom, $r1, $label);
        $p->appendChild($r1);

        $r2 = $normTpl ? clone $normTpl : $dom->createElementNS(self::W, 'w:r');
        $this->fillRun($dom, $r2, $value);
        $p->appendChild($r2);
    }

    private function centerP(DOMDocument $dom, DOMXPath $xp, DOMElement $p): void
    {
        $pPr = $xp->query('./w:pPr', $p)->item(0);
        if (!$pPr instanceof DOMElement) {
            $pPr = $dom->createElementNS(self::W, 'w:pPr');
            $p->insertBefore($pPr, $p->firstChild);
        }
        $jc = $xp->query('./w:jc', $pPr)->item(0);
        if ($jc instanceof DOMElement) {
            $jc->setAttributeNS(self::W, 'w:val', 'center');
        } else {
            $newJc = $dom->createElementNS(self::W, 'w:jc');
            $newJc->setAttributeNS(self::W, 'w:val', 'center');
            $pPr->appendChild($newJc);
        }
    }

    private function setCellByIndex(DOMXPath $xp, $rows, int $r, int $c, string $text): void
    {
        $row = $rows->item($r);
        if (!$row instanceof DOMElement) {
            return;
        }
        $cell = $xp->query('./w:tc', $row)->item($c);
        if (!$cell instanceof DOMElement) {
            return;
        }
        $p = $xp->query('./w:p', $cell)->item(0);
        if ($p instanceof DOMElement) {
            $this->setPText($row->ownerDocument, $xp, $p, $text);
        }
    }

    private function tteImageParagraph(DOMDocument $dom, ?string $align = 'center'): DOMElement
    {
        $p = $dom->createElementNS(self::W, 'w:p');
        $pPr = $dom->createElementNS(self::W, 'w:pPr');
        $jc = $dom->createElementNS(self::W, 'w:jc');
        $jc->setAttributeNS(self::W, 'w:val', $align);
        $pPr->appendChild($jc);
        $p->appendChild($pPr);

        $run = $dom->createElementNS(self::W, 'w:r');
        $run->appendChild(TteResolverService::createWordDrawingXml(
            $dom,
            'rIdTtePembuat',
            1001,
            'Spesimen TTE Pembuat',
            135,
            60
        ));
        $p->appendChild($run);

        return $p;
    }

    private function mergeRow(DOMDocument $dom, DOMXPath $xp, DOMElement $row, int $span): void
    {
        $cells = $xp->query('./w:tc', $row);
        if ($cells->length === 0) {
            return;
        }
        $first = $cells->item(0);
        if (!$first instanceof DOMElement) {
            return;
        }
        $tcPr = $xp->query('./w:tcPr', $first)->item(0);
        if (!$tcPr instanceof DOMElement) {
            $tcPr = $dom->createElementNS(self::W, 'w:tcPr');
            $first->insertBefore($tcPr, $first->firstChild);
        }
        $gridSpan = $dom->createElementNS(self::W, 'w:gridSpan');
        $gridSpan->setAttributeNS(self::W, 'w:val', (string) $span);
        $tcPr->appendChild($gridSpan);

        for ($i = $cells->length - 1; $i >= 1; $i--) {
            $c = $cells->item($i);
            $c->parentNode->removeChild($c);
        }
    }
}
