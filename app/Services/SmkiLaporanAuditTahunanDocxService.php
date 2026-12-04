<?php

namespace App\Services;

use App\Models\SmkiLaporanAuditTahunan;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\AuditTahunanDocxSectionsTrait;
use App\Services\Traits\LaporanAuditTahunanHelperTrait;
use DOMDocument;
use DOMXPath;
use Exception;
use ZipArchive;

/**
 * Generator DOCX FR-008 (Formulir Tahunan Audit Internal) berbasis template resmi:
 * resources/templates/FR-008 Formulir Program Tahunan Audit Internal.docx
 */
class SmkiLaporanAuditTahunanDocxService
{
    use FillsDocxTemplate;
    use LaporanAuditTahunanHelperTrait;
    use AuditTahunanDocxSectionsTrait;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const MIN_ROWS = 9;

    public static function getTemplatePath(): string
    {
        $paths = [
            resource_path('templates/FR-008 Formulir Program Tahunan Audit Internal.docx'),
            storage_path('app/templates/FR-008 Formulir Program Tahunan Audit Internal.docx'),
        ];
        foreach ($paths as $p) {
            if (file_exists($p)) {
                return $p;
            }
        }
        throw new Exception('Template dokumen FR-008 tidak ditemukan di resources/templates.');
    }

    public function generate(SmkiLaporanAuditTahunan $laporan, array $overrides = []): string
    {
        $laporan->loadMissing(['timAuditor', 'objekAudit.klausul', 'objekAudit.jadwal']);

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $out = $tempDir . '/FR-008_' . $laporan->tahun_smki . '_' . uniqid() . '.docx';
        if (!copy(self::getTemplatePath(), $out)) {
            throw new Exception('Gagal menyalin template FR-008.');
        }

        $zip = new ZipArchive();
        if ($zip->open($out) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $hXml = $zip->getFromName('word/header1.xml');
        if ($hXml) {
            [$hDom, $hXp] = $this->load($hXml);
            $tbl = $hXp->query('//w:tbl')->item(0);
            if ($tbl) {
                $rows = $hXp->query('./w:tr', $tbl);
                $this->setCellByIndex($hXp, $rows, 0, 1, 'Formulir Tahunan Audit Internal');
                $this->setCellByIndex($hXp, $rows, 0, 2, 'No: ' . $laporan->no_dokumen);
                $this->setCellByIndex($hXp, $rows, 1, 2, 'Rev: ' . $laporan->no_revisi);
                $zip->addFromString('word/header1.xml', $hDom->saveXML());
            }
        }

        $xml = $zip->getFromName('word/document.xml');
        if (!$xml) {
            $zip->close();
            throw new Exception('word/document.xml tidak ditemukan pada template FR-008.');
        }
        [$dom, $xp] = $this->load($xml);
        $this->fill($dom, $xp, $laporan, $zip, $overrides);
        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $out;
    }

    private function load(string $xml): array
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        @$dom->loadXML($xml);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::W);
        return [$dom, $xp];
    }

    private function fill(DOMDocument $dom, DOMXPath $xp, SmkiLaporanAuditTahunan $l, ZipArchive $zip, array $overrides = []): void
    {
        $outer = $xp->query('//w:body/w:tbl')->item(0);
        if (!$outer) {
            throw new Exception('Tabel utama FR-008 tidak ditemukan.');
        }

        $oRows = $xp->query('./w:tr', $outer);
        $this->fillHeaderKop($dom, $xp, $oRows, $l);

        $nested = $xp->query('.//w:tbl', $oRows->item(3))->item(0);
        if (!$nested) {
            throw new Exception('Tabel isi formulir FR-008 tidak ditemukan.');
        }
        $rows = iterator_to_array($xp->query('./w:tr', $nested));

        [$headerIdx, $dataIdx, $sigLabelIdx] = $this->locateTableSections($xp, $rows);
        if ($headerIdx === null || empty($dataIdx)) {
            throw new Exception('Struktur tabel jadwal FR-008 tidak sesuai template.');
        }

        $dataRow0 = $rows[$dataIdx[0]];
        $dataCells0 = $xp->query('./w:tc', $dataRow0);
        $tplData = $this->cloneRun($xp, $xp->query('./w:p', $dataCells0->item(0))->item(0), true);

        $this->fillMetadataRows($dom, $xp, $rows, $headerIdx, $l);
        $this->fillObjekAuditRows($dom, $xp, $nested, $rows, $dataIdx, $sigLabelIdx, $tplData, $l);
        $this->fillSignatures($dom, $xp, $zip, $rows, $sigLabelIdx, $tplData, $l, $overrides);
    }

    private function fillHeaderKop(DOMDocument $dom, DOMXPath $xp, \DOMNodeList $oRows, SmkiLaporanAuditTahunan $l): void
    {
        $refRun = null;
        $r1c4 = $xp->query('./w:tc', $oRows->item(1))->item(4);
        if ($r1c4) {
            $refP = $xp->query('./w:p', $r1c4)->item(0);
            $refRun = $refP ? $this->cloneRun($xp, $refP) : null;
        }
        $vals = [0 => $l->no_dokumen, 1 => $l->no_revisi, 2 => $this->tanggalIndo($l->tanggal_berlaku)];
        foreach ($vals as $ri => $v) {
            $cell = $xp->query('./w:tc', $oRows->item($ri))->item(4);
            $p = $cell ? $xp->query('./w:p', $cell)->item(0) : null;
            if ($p) {
                $this->setPText($dom, $xp, $p, (string) $v, $refRun);
            }
        }
    }

    private function locateTableSections(DOMXPath $xp, array $rows): array
    {
        $headerIdx = null;
        $dataIdx = [];
        $sigLabelIdx = null;
        foreach ($rows as $i => $row) {
            $first = trim($this->text($xp, $xp->query('./w:tc', $row)->item(0)));
            if ($first === 'No') {
                $headerIdx = $i;
            } elseif ($headerIdx !== null && preg_match('/^\d+$/', $first)) {
                $dataIdx[] = $i;
            } elseif (str_starts_with($first, 'Disahkan')) {
                $sigLabelIdx = $i;
            }
        }
        return [$headerIdx, $dataIdx, $sigLabelIdx];
    }

    private function fillMetadataRows(DOMDocument $dom, DOMXPath $xp, array $rows, int $headerIdx, SmkiLaporanAuditTahunan $l): void
    {
        foreach ($rows as $i => $row) {
            if ($i >= $headerIdx) {
                break;
            }
            $cells = $xp->query('./w:tc', $row);
            $first = trim($this->text($xp, $cells->item(0)));
            $p0 = $xp->query('./w:p', $cells->item(0))->item(0);

            if (str_starts_with($first, 'Sistem Manajemen')) {
                $this->setHeaderYearCell($dom, $xp, $cells, (string) $l->tahun_smki);
                continue;
            }
            if (str_starts_with($first, 'Lead Auditor')) {
                $this->fillAuditors($dom, $xp, $cells->item(0), $l);
                continue;
            }
            if (str_starts_with($first, 'Kriteria Audit') || str_starts_with($first, 'Tujuan') || str_starts_with($first, 'Tim Auditor')) {
                $this->mergeAndFillHeaderLabel($dom, $xp, $row, $p0, $first, $l);
            }
        }
    }

    private function setHeaderYearCell(DOMDocument $dom, DOMXPath $xp, $cells, string $tahun): void
    {
        $tp = $cells->length > 1 ? $xp->query('./w:p', $cells->item(1))->item(0) : null;
        if ($tp) {
            $this->setLabelValue($dom, $xp, $tp, 'Tahun:', $tahun);
        }
    }

    private function mergeAndFillHeaderLabel(DOMDocument $dom, DOMXPath $xp, $row, $p0, string $first, $l): void
    {
        $this->mergeRow($dom, $xp, $row, 15);
        if (str_starts_with($first, 'Kriteria Audit')) {
            $this->setLabelValue($dom, $xp, $p0, 'Kriteria Audit:', (string) $l->kriteria_audit);
        } elseif (str_starts_with($first, 'Tujuan')) {
            $this->setLabelValue($dom, $xp, $p0, 'Tujuan:', (string) $l->tujuan);
        }
    }
}
