<?php

namespace App\Services\Traits;

use App\Models\SmkiByodForm;
use App\Services\TteResolverService;
use DOMDocument;
use DOMElement;
use DOMXPath;

trait ByodDocxLayoutTrait
{
    private const CONTENT_WIDTH = 10466;

    private function applyPortraitLayout($xp): void
    {
        $pgSz = $xp->query('//w:body/w:sectPr/w:pgSz')->item(0);
        if ($pgSz) {
            $pgSz->setAttributeNS(self::W_NS, 'w:w', '11906');
            $pgSz->setAttributeNS(self::W_NS, 'w:h', '16838');
            $pgSz->removeAttributeNS(self::W_NS, 'orient');
        }
        $pgMar = $xp->query('//w:body/w:sectPr/w:pgMar')->item(0);
        if ($pgMar) {
            $pgMar->setAttributeNS(self::W_NS, 'w:left', '720');
            $pgMar->setAttributeNS(self::W_NS, 'w:right', '720');
        }
        $this->fitTablesToWidth($xp, self::CONTENT_WIDTH, '//w:body/w:tbl');

        $tables = $xp->query('//w:body/w:tbl');
        if ($tables->length >= 2) {
            $this->adjustByodTableWidths($xp, $tables->item(1));
        }

        foreach ($xp->query('//*[local-name()="positionH"]/*[local-name()="posOffset"]') as $o) {
            $o->nodeValue = (string) max(0, ((int) $o->nodeValue) - 909680);
        }
        foreach ($xp->query('//*[@style]') as $el) {
            $style = $el->getAttribute('style');
            if (strpos($style, 'position:absolute') !== false && preg_match('/margin-left:([\d.]+)pt/', $style, $m)) {
                $el->setAttribute('style', preg_replace('/margin-left:[\d.]+pt/', 'margin-left:' . round(max(0, (float) $m[1] - 71.6), 1) . 'pt', $style, 1));
            }
        }
    }

    private function adjustByodTableWidths(DOMXPath $xp, DOMElement $tbl): void
    {
        $widths = [700, 2100, 1800, 1500, 2100, 2266];
        foreach ($xp->query('w:tblGrid/w:gridCol', $tbl) as $i => $g) {
            if (isset($widths[$i])) {
                $g->setAttributeNS(self::W_NS, 'w:w', (string) $widths[$i]);
            }
        }
        foreach ($xp->query('w:tr', $tbl) as $tr) {
            $this->applyRowCellWidths($xp, $tr, $widths);
        }
    }

    private function applyRowCellWidths(DOMXPath $xp, DOMElement $tr, array $widths): void
    {
        foreach ($xp->query('w:tc/w:tcPr/w:tcW', $tr) as $i => $w) {
            if (isset($widths[$i])) {
                $w->setAttributeNS(self::W_NS, 'w:w', (string) $widths[$i]);
            }
        }
    }

    private function fillTteImage($zip, $dom, $xp, SmkiByodForm $form): void
    {
        $nip = trim((string) $form->nip);
        $nama = trim((string) $form->nama);

        $holders = [];
        foreach ($xp->query('//w:body/w:p') as $p) {
            if (strpos($p->textContent, 'Spesimen TTE') !== false) {
                $holders[] = $p;
            }
        }
        if ($holders === []) {
            return;
        }

        $anchor = $holders[0];
        $remove = $this->collectRemovableTteShapes($anchor, $holders);

        $path = ($nip === '' && $nama === '') ? null : app(TteResolverService::class)->imagePath($nip, $nama);
        $inserted = $this->tryInsertByodTteImage($zip, $dom, $xp, $anchor, $path);

        if (!$inserted && $nama !== '') {
            $this->insertByodFallbackText($dom, $anchor, $nama, $nip);
        }

        foreach ($remove as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }

    private function collectRemovableTteShapes($anchor, array $holders): array
    {
        $holderIds = [];
        foreach ($holders as $h) {
            $holderIds[spl_object_id($h)] = true;
        }

        $remove = $holders;
        $prev = $anchor->previousSibling;
        while ($prev instanceof DOMElement && $prev->localName === 'p') {
            $isHolder = isset($holderIds[spl_object_id($prev)]);
            if (!$isHolder && !$this->isEmptyDrawingShape($prev)) {
                break;
            }
            $remove[] = $prev;
            $prev = $prev->previousSibling;
        }
        return $remove;
    }

    private function isEmptyDrawingShape(DOMElement $p): bool
    {
        $hasDrawing = $p->getElementsByTagNameNS(self::W_NS, 'drawing')->length > 0;
        $hasPicture = $p->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/main', 'blip')->length > 0;
        if (!$hasDrawing || $hasPicture) {
            return false;
        }
        foreach ($p->getElementsByTagNameNS(self::W_NS, 't') as $node) {
            if (trim((string) $node->nodeValue) !== '') {
                return false;
            }
        }
        return true;
    }

    private function tryInsertByodTteImage($zip, $dom, $xp, $anchor, ?string $path): bool
    {
        if ($path === null) {
            return false;
        }
        $imgPara = $this->tteImageParagraph($dom);
        if ($this->insertImageIntoParagraph($zip, $dom, $xp, $imgPara, $path, 360)) {
            $anchor->parentNode->insertBefore($imgPara, $anchor);
            return true;
        }
        return false;
    }

    private function insertByodFallbackText(DOMDocument $dom, $anchor, string $nama, string $nip): void
    {
        $namePara = $this->tteImageParagraph($dom, 'center');
        $run = $dom->createElementNS(self::W_NS, 'w:r');
        $textNode = $dom->createElementNS(self::W_NS, 'w:t');
        $textNode->appendChild($dom->createTextNode('(' . $nama . ')'));
        $run->appendChild($textNode);
        $namePara->appendChild($run);
        $anchor->parentNode->insertBefore($namePara, $anchor);

        if ($nip !== '') {
            $nipPara = $this->tteImageParagraph($dom, 'center');
            $nipRun = $dom->createElementNS(self::W_NS, 'w:r');
            $nipText = $dom->createElementNS(self::W_NS, 'w:t');
            $nipText->appendChild($dom->createTextNode('NIP. ' . $nip));
            $nipRun->appendChild($nipText);
            $nipPara->appendChild($nipRun);
            $anchor->parentNode->insertBefore($nipPara, $anchor);
        }
    }

    private function tteImageParagraph($dom, ?string $align = 'center')
    {
        $p = $dom->createElementNS(self::W_NS, 'w:p');
        $pPr = $dom->createElementNS(self::W_NS, 'w:pPr');

        $spacing = $dom->createElementNS(self::W_NS, 'w:spacing');
        $spacing->setAttributeNS(self::W_NS, 'w:before', '60');
        $spacing->setAttributeNS(self::W_NS, 'w:after', '60');
        $pPr->appendChild($spacing);

        if ($align !== null) {
            $jc = $dom->createElementNS(self::W_NS, 'w:jc');
            $jc->setAttributeNS(self::W_NS, 'w:val', $align);
            $pPr->appendChild($jc);
        }

        $p->appendChild($pPr);
        return $p;
    }

    private function useNumPagesField(DOMDocument $dom, $xp): void
    {
        foreach ($xp->query('//w:t') as $t) {
            if ($t->nodeValue !== ' of 1') {
                continue;
            }
            $this->replaceWithNumPagesRuns($dom, $xp, $t);
            break;
        }
    }

    private function replaceWithNumPagesRuns(DOMDocument $dom, $xp, $t): void
    {
        $run = $t->parentNode;
        $t->nodeValue = ' of ';
        $rPr = $xp->query('w:rPr', $run)->item(0);
        $after = $run->nextSibling;
        $parent = $run->parentNode;

        foreach (['begin' => null, 'instr' => null, 'separate' => null, 'text' => '1', 'end' => null] as $kind => $text) {
            $parent->insertBefore($this->buildNumPagesFieldRun($dom, $rPr, $kind, $text), $after);
        }
    }

    private function buildNumPagesFieldRun(DOMDocument $dom, $rPr, string $kind, ?string $text)
    {
        $r = $dom->createElementNS(self::W_NS, 'w:r');
        if ($rPr) {
            $r->appendChild($rPr->cloneNode(true));
        }
        if ($kind === 'instr') {
            $i = $dom->createElementNS(self::W_NS, 'w:instrText');
            $i->setAttributeNS(self::XML_NS, 'xml:space', 'preserve');
            $i->appendChild($dom->createTextNode(' NUMPAGES '));
            $r->appendChild($i);
        } elseif ($kind === 'text') {
            $tt = $dom->createElementNS(self::W_NS, 'w:t');
            $tt->appendChild($dom->createTextNode((string) $text));
            $r->appendChild($tt);
        } else {
            $f = $dom->createElementNS(self::W_NS, 'w:fldChar');
            $f->setAttributeNS(self::W_NS, 'w:fldCharType', $kind);
            $r->appendChild($f);
        }
        return $r;
    }
}
