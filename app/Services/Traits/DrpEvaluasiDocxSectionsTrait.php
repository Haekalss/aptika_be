<?php

namespace App\Services\Traits;

use App\Models\SmkiDrpEvaluasi;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Exception;
use ZipArchive;

trait DrpEvaluasiDocxSectionsTrait
{
    private function fillSignature(DOMDocument $dom, DOMXPath $xp, DOMNode $table, SmkiDrpEvaluasi $e, array $tteOk = []): void
    {
        $rows = $xp->query('w:tr', $table);
        if ($rows->length < 3) {
            throw new Exception('Tabel tanda tangan pada template FR-039 tidak valid.');
        }
        $people = [
            [$e->dibuat_oleh_nama, $e->dibuat_oleh_tanggal, $e->dibuat_oleh_nip],
            [$e->diperiksa_oleh_nama, $e->diperiksa_oleh_tanggal, $e->diperiksa_oleh_nip],
            [$e->disetujui_oleh_nama, $e->disetujui_oleh_tanggal, $e->disetujui_oleh_nip],
        ];
        $dateCells = $xp->query('w:tc', $rows->item(1));
        $signCells = $xp->query('w:tc', $rows->item(2));
        foreach ($people as $i => [$nama, $tanggal, $nip]) {
            if ($tanggal && $i < $dateCells->length) {
                $this->writeDateCell($dom, $xp, $dateCells->item($i), $tanggal);
            }
            if (!empty($tteOk[$i])) {
                continue;
            }
            $nama = trim((string) $nama);
            $nip = trim((string) $nip);
            if ($nama === '' || $i >= $signCells->length) {
                continue;
            }
            $this->applyDrpSignerText($dom, $xp, $signCells->item($i), $nama, $nip);
        }
    }

    private function applyDrpSignerText(DOMDocument $dom, DOMXPath $xp, DOMNode $cell, string $nama, string $nip): void
    {
        $tcPr = $xp->query('w:tcPr', $cell)->item(0);
        if ($tcPr && !$xp->query('w:vAlign', $tcPr)->length) {
            $va = $dom->createElementNS(self::W_NS, 'w:vAlign');
            $va->setAttributeNS(self::W_NS, 'w:val', 'bottom');
            $tcPr->appendChild($va);
        }
        $p = $xp->query('w:p', $cell)->item(0);
        if (!$p) {
            return;
        }
        $rPr = $this->dataRPr($dom, 22);
        $this->setParagraphText($dom, $xp, $p, '(' . $nama . ')', 'center', $rPr);
        if ($nip !== '') {
            $nipPara = $p->cloneNode(true);
            $this->setParagraphText($dom, $xp, $nipPara, 'NIP. ' . $nip, 'center', $rPr);
            $p->parentNode->insertBefore($nipPara, $p->nextSibling);
        }
    }

    private function fillTteImages(DOMDocument $dom, DOMXPath $xp, ZipArchive $zip, DOMNode $table, SmkiDrpEvaluasi $e): array
    {
        $people = [
            [trim((string) $e->dibuat_oleh_nama), trim((string) $e->dibuat_oleh_nip)],
            [trim((string) $e->diperiksa_oleh_nama), trim((string) $e->diperiksa_oleh_nip)],
            [trim((string) $e->disetujui_oleh_nama), trim((string) $e->disetujui_oleh_nip)],
        ];

        $rows = $xp->query('w:tr', $table);
        if ($rows->length < 3) {
            return [];
        }
        $signCells = $xp->query('w:tc', $rows->item(2));
        if ($signCells->length === 0) {
            return [];
        }

        $ok = [];
        foreach ($people as $i => [$nama, $nip]) {
            if (($nama === '' && $nip === '') || $i >= $signCells->length) {
                continue;
            }
            $path = $this->resolveTtePath($nip, $nama);
            if ($path === null) {
                continue;
            }
            $firstPara = $xp->query('w:p', $signCells->item($i))->item(0);
            if (!$firstPara) {
                continue;
            }
            $imgPara = $this->tteImageParagraph($dom, 'center');
            if ($this->insertTteImage($zip, $dom, $xp, $imgPara, $path, 170)) {
                $firstPara->parentNode->insertBefore($imgPara, $firstPara);
                $ok[$i] = true;
            }
        }

        return $ok;
    }

    private function fillLampiran(DOMDocument $dom, DOMXPath $xp, SmkiDrpEvaluasi $e): void
    {
        $text = trim((string) $e->lampiran);
        if ($text === '') {
            return;
        }
        foreach ($xp->query('//w:body/w:p') as $p) {
            if (strpos($p->textContent, 'Lampiran Laporan Pengujian DRP') === false) {
                continue;
            }
            $next = $p->nextSibling;
            while ($next && $next->nodeName === 'w:p' && trim($next->textContent) !== '') {
                $next = $next->nextSibling;
            }
            if ($next && $next->nodeName === 'w:p') {
                $this->setParagraphText($dom, $xp, $next, $text, 'left', $this->dataRPr($dom, 22));
            }
            break;
        }
    }

    private function normalizeDataRow(DOMDocument $dom, DOMXPath $xp, DOMNode $tr): void
    {
        foreach ($xp->query('w:tc', $tr) as $tc) {
            $tcPr = $xp->query('w:tcPr', $tc)->item(0);
            if (!$tcPr) {
                continue;
            }
            foreach (iterator_to_array($xp->query('w:vMerge|w:vAlign|w:tcBorders', $tcPr)) as $n) {
                $tcPr->removeChild($n);
            }
            $borders = $dom->createElementNS(self::W_NS, 'w:tcBorders');
            foreach (['top', 'left', 'bottom', 'right'] as $side) {
                $b = $dom->createElementNS(self::W_NS, 'w:' . $side);
                $b->setAttributeNS(self::W_NS, 'w:val', 'single');
                $b->setAttributeNS(self::W_NS, 'w:sz', '4');
                $b->setAttributeNS(self::W_NS, 'w:space', '0');
                $b->setAttributeNS(self::W_NS, 'w:color', '000000');
                $borders->appendChild($b);
            }
            $ref = $this->findBorderInsertRef($tcPr);
            $ref ? $tcPr->insertBefore($borders, $ref) : $tcPr->appendChild($borders);
        }
    }

    private function writeDateCell(DOMDocument $dom, DOMXPath $xp, DOMNode $cell, $tanggal): void
    {
        $p = $xp->query('w:p', $cell)->item(0);
        if ($p) {
            $this->setParagraphText($dom, $xp, $p, 'Tanggal: ' . $this->tanggalIndo($tanggal));
        }
    }

    private function findBorderInsertRef(DOMNode $tcPr): ?DOMNode
    {
        foreach ($tcPr->childNodes as $c) {
            if (in_array($c->localName, ['shd', 'noWrap', 'tcMar', 'textDirection', 'tcFitText', 'vAlign', 'hideMark'], true)) {
                return $c;
            }
        }
        return null;
    }

    private function writeRow(DOMDocument $dom, DOMXPath $xp, DOMNode $tr, array $values, DOMNode $rPr): void
    {
        $cells = $xp->query('w:tc', $tr);
        foreach ($values as $c => $text) {
            if ($c >= $cells->length) {
                break;
            }
            $tc = $cells->item($c);
            $paras = $xp->query('w:p', $tc);
            for ($i = $paras->length - 1; $i >= 1; $i--) {
                $tc->removeChild($paras->item($i));
            }
            $this->writeParagraph($dom, $xp, $paras->item(0), $text, $rPr, 240, 40);
        }
    }

    private function writeParagraph(DOMDocument $dom, DOMXPath $xp, DOMNode $p, string $text, DOMNode $rPr, int $line, int $gap): void
    {
        $pPr = $dom->createElementNS(self::W_NS, 'w:pPr');
        $sp = $dom->createElementNS(self::W_NS, 'w:spacing');
        $sp->setAttributeNS(self::W_NS, 'w:before', (string) $gap);
        $sp->setAttributeNS(self::W_NS, 'w:after', (string) $gap);
        $sp->setAttributeNS(self::W_NS, 'w:line', (string) $line);
        $sp->setAttributeNS(self::W_NS, 'w:lineRule', 'auto');
        $pPr->appendChild($sp);
        $jc = $dom->createElementNS(self::W_NS, 'w:jc');
        $jc->setAttributeNS(self::W_NS, 'w:val', 'left');
        $pPr->appendChild($jc);
        $pPr->appendChild($rPr->cloneNode(true));
        while ($p->firstChild) {
            $p->removeChild($p->firstChild);
        }
        $p->appendChild($pPr);
        $p->appendChild($this->makeRun($dom, trim($text), $rPr));
    }
}
