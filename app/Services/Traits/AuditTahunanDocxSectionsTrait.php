<?php

namespace App\Services\Traits;

use App\Models\SmkiLaporanAuditTahunan;
use App\Services\TteResolverService;
use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use ZipArchive;

trait AuditTahunanDocxSectionsTrait
{
    private function fillObjekAuditRows(DOMDocument $dom, DOMXPath $xp, DOMElement $nested, array $rows, array $dataIdx, ?int $sigLabelIdx, $tplData, SmkiLaporanAuditTahunan $l): void
    {
        $dataRow0 = $rows[$dataIdx[0]];
        $objeks = $l->objekAudit->values();
        $total = max($objeks->count(), self::MIN_ROWS);
        $templateRow = $dataRow0->cloneNode(true);
        foreach ($dataIdx as $i) {
            $nested->removeChild($rows[$i]);
        }
        $anchor = $sigLabelIdx !== null ? $rows[$sigLabelIdx] : null;

        for ($n = 0; $n < $total; $n++) {
            $row = $templateRow->cloneNode(true);
            $cells = $xp->query('./w:tc', $row);
            $o = $objeks[$n] ?? null;
            $vals = $this->buildObjekRowValues($o, $n);

            $this->populateRowCells($dom, $xp, $cells, $vals, $tplData, $o !== null, $n);

            if ($anchor) {
                $nested->insertBefore($row, $anchor);
            } else {
                $nested->appendChild($row);
            }
        }
    }

    private function buildObjekRowValues($o, int $n): array
    {
        $vals = [(string) ($n + 1)];
        if (!$o) {
            return $vals;
        }
        $name = trim(($o->kode_objek ? $o->kode_objek . ' - ' : '') . $o->objek_audit . ($o->unit_kerja ? ' (' . $o->unit_kerja . ')' : ''));
        $vals[] = $name;
        $vals[] = $o->klausul->pluck('klausul_annex')->implode("\n");
        $months = $o->jadwal->pluck('bulan')->map(fn ($b) => (int) $b)->all();
        for ($m = 1; $m <= 12; $m++) {
            $vals[] = in_array($m, $months, true) ? '√' : '';
        }
        return $vals;
    }

    private function fillSignatures(DOMDocument $dom, DOMXPath $xp, ZipArchive $zip, array $rows, ?int $sigLabelIdx, $tplData, SmkiLaporanAuditTahunan $l, array $overrides): void
    {
        if ($sigLabelIdx === null || !isset($rows[$sigLabelIdx + 1])) {
            return;
        }
        $sig = $rows[$sigLabelIdx + 1];
        $cells = $xp->query('./w:tc', $sig);
        $pairs = [
            0 => [$overrides['disahkan_oleh'] ?? $l->disahkan_oleh, $overrides['disahkan_nip'] ?? '', $l->jabatan_pengesah],
            1 => [$overrides['disusun_oleh'] ?? $l->disusun_oleh, $overrides['disusun_nip'] ?? '', $l->jabatan_penyusun],
        ];
        foreach ($pairs as $ci => [$nama, $nip, $jabatan]) {
            $cell = $cells->item($ci);
            if ($cell) {
                $this->applySingleSignature($dom, $xp, $zip, $cell, trim((string) $nama), trim((string) $nip), $jabatan, $tplData);
            }
        }
    }

    private function applySingleSignature(DOMDocument $dom, DOMXPath $xp, ZipArchive $zip, DOMElement $cell, string $nama, string $nip, ?string $jabatan, $tplData): void
    {
        $paras = iterator_to_array($xp->query('./w:p', $cell));
        $target = null;
        foreach ($paras as $p) {
            if (str_contains(trim($this->text($xp, $p)), '(…')) {
                $target = $p;
                break;
            }
        }

        if ($target) {
            $this->applyAuditTahunanSignature($zip, $dom, $xp, $target, $nip, $nama);
        }

        if ($jabatan && count($paras) > 0) {
            $this->setPText($dom, $xp, $paras[0], (string) $jabatan, $tplData);
            $this->centerP($dom, $xp, $paras[0]);
        }
    }

    private function removePrecedingEmptyParagraphs(DOMXPath $xp, DOMElement $target): void
    {
        $prev = $target->previousSibling;
        while ($prev instanceof DOMElement
            && $prev->localName === 'p'
            && trim($this->text($xp, $prev)) === ''
            && !$this->hasChild($prev, 'drawing')) {
            $node = $prev;
            $prev = $prev->previousSibling;
            $node->parentNode->removeChild($node);
        }
    }

    private function renderTextSignature(DOMDocument $dom, DOMXPath $xp, DOMElement $target, string $nama, string $nip): void
    {
        $this->setPText($dom, $xp, $target, '(' . ($nama ?: '…………………………………….') . ')');
        if ($nip !== '') {
            $nipPara = $target->cloneNode(true);
            $this->setPText($dom, $xp, $nipPara, 'NIP. ' . $nip);
            $this->centerP($dom, $xp, $nipPara);
            $target->parentNode->insertBefore($nipPara, $target->nextSibling);
        }
    }

    private function fillAuditors(DOMDocument $dom, DOMXPath $xp, DOMElement $cell, SmkiLaporanAuditTahunan $l): void
    {
        $paras = iterator_to_array($xp->query('./w:p', $cell));
        $leadP = null;
        $audP = null;
        foreach ($paras as $p) {
            $t = trim($this->text($xp, $p));
            if (str_starts_with($t, 'Lead Auditor')) {
                $leadP = $p;
            } elseif (str_starts_with($t, 'Auditor')) {
                $audP = $p;
            }
        }
        $tim = $l->timAuditor->values();
        $lead = $tim->firstWhere('peran', 'Lead Auditor');
        $others = $tim->filter(fn ($t) => $t->peran !== 'Lead Auditor')->values();

        $fmt = fn ($t) => $t->nama_auditor . ($t->unit_kerja && $t->unit_kerja !== '-' ? ' (' . $t->unit_kerja . ')' : '');

        if ($leadP) {
            $this->setLabelValue($dom, $xp, $leadP, 'Lead Auditor:', $lead ? $fmt($lead) : '');
        }
        if (!$audP) {
            return;
        }
        $tplRun = $this->cloneRun($xp, $audP, true);

        $empties = [];
        $seen = false;
        foreach ($paras as $p) {
            if ($p === $audP) {
                $seen = true;
                continue;
            }
            if ($seen && trim($this->text($xp, $p)) === '') {
                $empties[] = $p;
            }
        }
        $prev = $audP;
        foreach ($others as $i => $t) {
            $line = ($i + 1) . '. ' . $fmt($t);
            $p = $empties[$i] ?? $this->cloneAuditorParagraph($xp, $audP, $prev);
            $this->setPText($dom, $xp, $p, $line, $tplRun);
            $prev = $p;
        }
    }

    private function cloneAuditorParagraph(DOMXPath $xp, $audP, $prev)
    {
        $p = $audP->cloneNode(false);
        $pPr = $xp->query('./w:pPr', $audP)->item(0);
        if ($pPr) {
            $p->appendChild($pPr->cloneNode(true));
        }
        $prev->parentNode->insertBefore($p, $prev->nextSibling);
        return $p;
    }

    private function populateRowCells(DOMDocument $dom, DOMXPath $xp, DOMNodeList $cells, array $vals, $tplData, bool $hasObj, int $n): void
    {
        foreach ($vals as $ci => $v) {
            $cell = $cells->item($ci);
            $p = $cell ? $xp->query('./w:p', $cell)->item(0) : null;
            if (!$p) {
                continue;
            }
            if ($v === '' && $ci > 0) {
                $this->clearParagraphRuns($xp, $p);
                continue;
            }
            $this->setPText($dom, $xp, $p, $v, $tplData);
            if ($ci === 0 || $ci >= 3) {
                $this->centerP($dom, $xp, $p);
            }
        }

        if (!$hasObj) {
            $this->clearAndNumberEmptyRow($dom, $xp, $cells, $tplData, $n);
        }
    }
}
