<?php

namespace App\Services\Concerns;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Helper manipulasi paragraf, sel, baris, dan tabel .docx (WordprocessingML)
 * yang dipakai oleh FillsDocxTemplate dan service ekspor SMKI.
 */
trait FillsDocxTableCells
{
    /** Salin <w:rPr> dari run pertama paragraf (atau pPr/rPr bila tidak ada run). */
    private function paragraphRPr(DOMXPath $xp, DOMNode $p, bool $last = false): ?DOMNode
    {
        $runs = $xp->query('w:r[w:t]', $p);
        $list = $runs->length > 0 ? $runs : $xp->query('w:r', $p);
        $idx = ((int) $last) * max(0, $list->length - 1);
        $run = $list->item($idx);
        $r = $run ? $xp->query('w:rPr', $run)->item(0) : null;
        $node = $r ?: $xp->query('w:pPr/w:rPr', $p)->item(0);

        return $node ? $node->cloneNode(true) : null;
    }

    private function makeRun(DOMDocument $dom, string $text, ?DOMNode $rPr = null, bool $bold = false): DOMElement
    {
        $run = $dom->createElementNS(self::W_NS, 'w:r');
        if ($rPr) {
            $clone = $rPr->cloneNode(true);
            $this->prependBoldIfNeeded($dom, $clone, $bold);
            $run->appendChild($clone);
        }
        foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
            if ($i > 0) {
                $run->appendChild($dom->createElementNS(self::W_NS, 'w:br'));
            }
            $t = $dom->createElementNS(self::W_NS, 'w:t');
            $t->appendChild($dom->createTextNode($line));
            $t->setAttributeNS(self::XML_NS, 'xml:space', 'preserve');
            $run->appendChild($t);
        }

        return $run;
    }

    private function prependBoldIfNeeded(DOMDocument $dom, DOMNode $rPr, bool $bold): void
    {
        if ($bold && !$this->hasChild($rPr, 'b')) {
            $rPr->insertBefore($dom->createElementNS(self::W_NS, 'w:b'), $rPr->firstChild);
        }
    }

    private function hasChild(DOMNode $node, string $local): bool
    {
        foreach ($node->childNodes as $c) {
            if ($c->localName === $local) {
                return true;
            }
        }

        return false;
    }

    /** Hapus semua run paragraf lalu tulis ulang sebagai satu run (format = run acuan). */
    private function setParagraphText(
        DOMDocument $dom,
        DOMXPath $xp,
        DOMNode $p,
        string $text,
        ?string $align = null,
        ?DOMNode $rPr = null
    ): void {
        $resolvedRPr = $rPr ?: $this->paragraphRPr($xp, $p);
        foreach (iterator_to_array($xp->query('w:r|w:hyperlink|w:proofErr|w:bookmarkStart|w:bookmarkEnd', $p)) as $n) {
            $p->removeChild($n);
        }
        if ($align) {
            $this->setAlign($dom, $xp, $p, $align);
        }
        $p->appendChild($this->makeRun($dom, $text, $resolvedRPr));
    }

    /** Tambah run di akhir paragraf (mis. nilai setelah "Label :"). */
    private function appendToParagraph(DOMDocument $dom, DOMXPath $xp, DOMNode $p, string $text): void
    {
        $p->appendChild($this->makeRun($dom, $text, $this->paragraphRPr($xp, $p)));
    }

    private function setAlign(DOMDocument $dom, DOMXPath $xp, DOMNode $p, string $align): void
    {
        $pPr = $xp->query('w:pPr', $p)->item(0)
            ?: $p->insertBefore($dom->createElementNS(self::W_NS, 'w:pPr'), $p->firstChild);
        $jc = $xp->query('w:jc', $pPr)->item(0);
        if (!$jc) {
            $jc = $dom->createElementNS(self::W_NS, 'w:jc');
            $pPr->insertBefore($jc, $xp->query('w:rPr', $pPr)->item(0));
        }
        $jc->setAttributeNS(self::W_NS, 'w:val', $align);
    }

    /** Isi sel tabel: paragraf pertama diisi teks, paragraf lain dibuang. */
    private function setCellText(
        DOMDocument $dom,
        DOMXPath $xp,
        DOMNode $cell,
        string $text,
        ?string $align = null,
        ?DOMNode $rPr = null
    ): void {
        $paras = $xp->query('w:p', $cell);
        $first = $paras->item(0);
        if (!$first) {
            return;
        }
        $this->setParagraphText($dom, $xp, $first, $text, $align, $rPr);
        for ($i = $paras->length - 1; $i >= 1; $i--) {
            $cell->removeChild($paras->item($i));
        }
    }

    /** Isi sel ke-$cellIndex pada sebuah baris tabel <w:tr>. */
    protected function setRowCellText(
        DOMDocument $dom,
        DOMXPath $xp,
        DOMNode $row,
        int $cellIndex,
        string $text,
        ?string $align = null,
        ?DOMNode $rPr = null
    ): void {
        $cell = $xp->query('w:tc', $row)->item($cellIndex);
        if ($cell) {
            $this->setCellText($dom, $xp, $cell, $text, $align, $rPr);
        }
    }

    private function preventRowSplit(DOMDocument $dom, DOMXPath $xp, DOMNode $row): void
    {
        $trPr = $xp->query('w:trPr', $row)->item(0)
            ?: $row->insertBefore($dom->createElementNS(self::W_NS, 'w:trPr'), $xp->query('*[local-name()!="tblPrEx"]', $row)->item(0));
        if (!$xp->query('w:cantSplit', $trPr)->length) {
            $trPr->insertBefore($dom->createElementNS(self::W_NS, 'w:cantSplit'), $trPr->firstChild);
        }
    }

    /**
     * Sesuaikan jumlah baris data tabel: baris acuan = baris data terakhir.
     *
     * @return DOMNode[] baris data yang siap diisi (sejumlah $needed)
     */
    private function ensureDataRows(DOMXPath $xp, DOMNode $table, int $firstDataRow, int $needed): array
    {
        $rows = $xp->query('w:tr', $table);
        $template = $rows->item($rows->length - 1);
        $existing = array_slice(iterator_to_array($rows), $firstDataRow);
        while (count($existing) < $needed) {
            $clone = $template->cloneNode(true);
            $table->appendChild($clone);
            $existing[] = $clone;
        }

        return $existing;
    }

    /**
     * Skalakan semua tabel (lebar tabel, grid, dan sel) ke lebar area isi dan hilangkan indentasi.
     */
    private function fitTablesToWidth($xp, int $target, string $query = '//w:tbl'): void
    {
        foreach ($xp->query($query) as $tbl) {
            $this->scaleSingleTableWidth($xp, $tbl, $target);
        }
    }

    private function scaleSingleTableWidth(DOMXPath $xp, DOMNode $tbl, int $target): void
    {
        $tblW = $xp->query('w:tblPr/w:tblW', $tbl)->item(0);
        $cur = (int) $tblW?->getAttributeNS(self::W_NS, 'w');
        if ($cur <= 0) {
            return;
        }
        $f = $target / $cur;
        $tblW->setAttributeNS(self::W_NS, 'w:w', (string) $target);
        $xp->query('w:tblPr/w:tblInd', $tbl)->item(0)?->setAttributeNS(self::W_NS, 'w:w', '0');
        foreach ($xp->query('w:tblGrid/w:gridCol|w:tr/w:tc/w:tcPr/w:tcW', $tbl) as $node) {
            $scaled = max(1, (int) round(((int) $node->getAttributeNS(self::W_NS, 'w')) * $f));
            $node->setAttributeNS(self::W_NS, 'w:w', (string) $scaled);
        }
    }
}
