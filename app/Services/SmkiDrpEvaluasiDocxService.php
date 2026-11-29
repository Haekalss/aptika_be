<?php

namespace App\Services;

use App\Models\SmkiDrpEvaluasi;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Concerns\InsertsTteImage;
use App\Services\Traits\DrpEvaluasiDocxLayoutTrait;
use App\Services\Traits\DrpEvaluasiDocxSectionsTrait;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Exception;
use ZipArchive;

/**
 * Ekspor Formulir Laporan Evaluasi dan Pengujian DRP (FR-039/KOM.03.05/SANDIKAMI)
 * ke .docx dengan mengisi template asli "FR-039 Formulir Evaluasi Pengujian DRP.docx".
 */
class SmkiDrpEvaluasiDocxService
{
    use FillsDocxTemplate;
    use DrpEvaluasiDocxLayoutTrait;
    use DrpEvaluasiDocxSectionsTrait;
    use InsertsTteImage;

    private const CONTENT_WIDTH = 10460;
    private const MIN_WAKTU = 2;
    private const MIN_PROSES = 8;
    private const MIN_TIM = 5;

    private const WIDTHS_WAKTU = [2800, 1900, 2000, 3760];
    private const WIDTHS_KOP = [1276, 4324, 1500, 300, 3060];
    private const WIDTHS_PROSES = [1900, 2700, 2200, 2400, 1260];

    public static function getTemplatePath(): string
    {
        $paths = [
            resource_path('templates/FR-039 Formulir Evaluasi Pengujian DRP.docx'),
            base_path('resources/templates/FR-039 Formulir Evaluasi Pengujian DRP.docx'),
            storage_path('app/templates/FR-039 Formulir Evaluasi Pengujian DRP.docx'),
        ];
        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception('Template dokumen FR-039 Formulir Evaluasi Pengujian DRP.docx tidak ditemukan di server.');
    }

    public function generateDocx(SmkiDrpEvaluasi $evaluasi): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $output = $tempDir . '/FR-039_generated_' . uniqid() . '.docx';
        if (!copy(self::getTemplatePath(), $output)) {
            throw new Exception('Gagal menyalin file template FR-039.');
        }

        $zip = new ZipArchive();
        if ($zip->open($output) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak memiliki word/document.xml.');
        }
        $xp = $this->docxXPath($dom);

        $tables = $xp->query('//w:body/w:tbl');
        if ($tables->length < 5) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-039 tidak valid.');
        }

        $this->fillInfo($dom, $xp, $tables->item(0), $evaluasi);
        $this->fillWaktu($dom, $xp, $tables->item(0), $evaluasi);
        $this->fillProsesDanTim($dom, $xp, $tables->item(1), $evaluasi);
        $hasTte = $this->fillTteImages($dom, $xp, $zip, $tables->item(3), $evaluasi);
        $this->fillSignature($dom, $xp, $tables->item(3), $evaluasi, $hasTte);
        $this->fillLampiran($dom, $xp, $evaluasi);
        $this->applyLayout($xp, $tables);
        $zip->addFromString('word/document.xml', $dom->saveXML());

        $header = $this->loadPart($zip, 'word/header1.xml');
        if ($header) {
            $hx = $this->docxXPath($header);
            $this->fitWidth($hx, '//w:tbl');
            $hTbl = $hx->query('//w:tbl')->item(0);
            if ($hTbl) {
                $this->setColumns($hx, $hTbl, self::WIDTHS_KOP);
            }
            $zip->addFromString('word/header1.xml', $header->saveXML());
        }

        $zip->close();

        return $output;
    }

    private function waktuPengujian(SmkiDrpEvaluasi $e): string
    {
        $text = $this->tanggalIndo($e->tanggal_pengujian);
        $mulai = $e->waktu_mulai ? substr((string) $e->waktu_mulai, 0, 5) : '';
        $selesai = $e->waktu_selesai ? substr((string) $e->waktu_selesai, 0, 5) : '';
        if ($mulai !== '' && $selesai !== '') {
            $text .= ', ' . $mulai . ' - ' . $selesai . ' WIB';
        } elseif ($mulai !== '' || $selesai !== '') {
            $text .= ', ' . ($mulai ?: $selesai) . ' WIB';
        }

        return $text;
    }

    private function fillInfo(DOMDocument $dom, DOMXPath $xp, DOMNode $table, SmkiDrpEvaluasi $e): void
    {
        $map = [
            'Tanggal dan Waktu Pengujian' => $this->waktuPengujian($e),
            'Tujuan Pengujian' => (string) $e->tujuan,
            'Cakupan Pengujian' => (string) $e->cakupan,
            'Tipe Pengujian' => (string) $e->tipe_pengujian,
            'Asumsi Bencana' => (string) $e->asumsi_bencana,
            'Asumsi Ketersediaan Sumber Daya' => (string) $e->asumsi_sumber_daya,
        ];

        foreach ($xp->query('w:tr', $table) as $tr) {
            $paras = $xp->query('w:tc/w:p', $tr);
            if ($paras->length < 2) {
                continue;
            }
            $label = trim(rtrim(trim($paras->item(0)->textContent), ':'));
            if (!array_key_exists($label, $map)) {
                continue;
            }
            $this->writeParagraph($dom, $xp, $paras->item(1), trim($map[$label]), $this->dataRPr($dom, 22), 276, 0);
        }
    }

    private function dataRPr(DOMDocument $dom, int $size = 20): DOMNode
    {
        $rPr = $dom->createElementNS(self::W_NS, 'w:rPr');
        $f = $dom->createElementNS(self::W_NS, 'w:rFonts');
        foreach (['ascii', 'cs', 'eastAsia', 'hAnsi'] as $a) {
            $f->setAttributeNS(self::W_NS, 'w:' . $a, 'Arial');
        }
        $rPr->appendChild($f);
        foreach (['sz', 'szCs'] as $tag) {
            $s = $dom->createElementNS(self::W_NS, 'w:' . $tag);
            $s->setAttributeNS(self::W_NS, 'w:val', (string) $size);
            $rPr->appendChild($s);
        }

        return $rPr;
    }

    private function fillWaktu(DOMDocument $dom, DOMXPath $xp, DOMNode $table, SmkiDrpEvaluasi $e): void
    {
        $rows = $xp->query('w:tr', $table);
        $headerIdx = null;
        foreach ($rows as $i => $tr) {
            if (trim($tr->textContent) !== '' && strpos($tr->textContent, 'Sistem TI') === 0) {
                $headerIdx = $i;
            }
        }
        if ($headerIdx === null) {
            throw new Exception('Tabel Persyaratan Waktu pada template FR-039 tidak ditemukan.');
        }

        $data = $e->waktu;
        $rowsData = $this->ensureDataRows($xp, $table, $headerIdx + 1, max(self::MIN_WAKTU, $data->count()));
        $rPr = $this->dataRPr($dom);
        foreach ($rowsData as $i => $tr) {
            $this->preventRowSplit($dom, $xp, $tr);
            $d = $data[$i] ?? null;
            $this->writeRow($dom, $xp, $tr, [
                $d ? (string) $d->sistem_ti : '',
                $d ? (string) $d->rto_ideal : '',
                $d ? (string) $d->pencapaian_rto : '',
                $d ? (string) $d->kendala : '',
            ], $rPr);
        }
    }

    private function fillProsesDanTim(DOMDocument $dom, DOMXPath $xp, DOMNode $table, SmkiDrpEvaluasi $e): void
    {
        $rows = $xp->query('w:tr', $table);
        $prosesHead = $teamTitle = $teamHead = null;
        foreach ($rows as $i => $tr) {
            $t = trim($tr->textContent);
            if (strpos($t, 'Proses') === 0 && strpos($t, 'Aktivitas') !== false) {
                $prosesHead = $i;
            } elseif (strpos($t, 'Evaluasi') === 0 && strpos($t, 'Team') !== false) {
                $teamTitle = $i;
            } elseif (strpos($t, 'Peran') === 0) {
                $teamHead = $i;
            }
        }
        if ($prosesHead === null || $teamTitle === null || $teamHead === null) {
            throw new Exception('Tabel Proses DRP / Team pada template FR-039 tidak ditemukan.');
        }

        $rowList = iterator_to_array($rows);
        $prosesRows = array_slice($rowList, $prosesHead + 1, $teamTitle - $prosesHead - 1);
        $timRows = array_slice($rowList, $teamHead + 1);

        foreach (array_merge($prosesRows, $timRows) as $tr) {
            $this->normalizeDataRow($dom, $xp, $tr);
        }

        $proses = $e->proses;
        $needed = max(self::MIN_PROSES, $proses->count());
        $last = end($prosesRows);
        $anchor = $last->nextSibling;
        while (count($prosesRows) < $needed) {
            $clone = $last->cloneNode(true);
            $table->insertBefore($clone, $anchor);
            $prosesRows[] = $clone;
        }

        $tim = $e->tim;
        $needed = max(self::MIN_TIM, $tim->count());
        $lastTim = end($timRows);
        while (count($timRows) < $needed) {
            $clone = $lastTim->cloneNode(true);
            $table->appendChild($clone);
            $timRows[] = $clone;
        }

        $rPr = $this->dataRPr($dom);
        foreach ($prosesRows as $i => $tr) {
            $this->preventRowSplit($dom, $xp, $tr);
            $d = $proses[$i] ?? null;
            $this->writeRow($dom, $xp, $tr, [
                $d ? (string) $d->proses : '',
                $d ? (string) $d->aktivitas : '',
                $d ? (string) $d->hasil_evaluasi : '',
                $d ? (string) $d->rekomendasi : '',
                $d ? (string) $d->pic : '',
            ], $rPr);
        }
        foreach ($timRows as $i => $tr) {
            $this->preventRowSplit($dom, $xp, $tr);
            $d = $tim[$i] ?? null;
            $this->writeRow($dom, $xp, $tr, [
                $d ? (string) $d->peran : '',
                $d ? (string) $d->tanggung_jawab : '',
                $d ? (string) $d->evaluasi : '',
                $d ? (string) $d->rekomendasi : '',
            ], $rPr);
        }
    }
}
