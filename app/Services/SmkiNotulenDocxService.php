<?php

namespace App\Services;

use App\Models\SmkiNotulen;
use App\Services\Concerns\InsertsTteImage;
use App\Services\Traits\NotulenDocxHelpersTrait;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;
use ZipArchive;

class SmkiNotulenDocxService
{
    use InsertsTteImage;
    use NotulenDocxHelpersTrait;

    public static function getTemplatePath(): string
    {
        $possiblePaths = [
            base_path('../FR-011-SMKI Formulir NOTULEN MANAGEMENT REVIEW SMKI.docx'),
            resource_path('templates/FR-011-SMKI Formulir NOTULEN MANAGEMENT REVIEW SMKI.docx'),
            base_path('resources/templates/FR-011-SMKI Formulir NOTULEN MANAGEMENT REVIEW SMKI.docx'),
            storage_path('app/templates/FR-011-SMKI Formulir NOTULEN MANAGEMENT REVIEW SMKI.docx'),
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception('Template dokumen FR-011 tidak ditemukan. Pastikan file FR-011-SMKI Formulir NOTULEN MANAGEMENT REVIEW SMKI.docx ada di direktori.');
    }

    public function generateDocx(SmkiNotulen $notulen): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeNum = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $notulen->nomor_notulen ?: 'FR-011');
        $outputPath = $tempDir . '/FR-011_' . $safeNum . '_' . uniqid() . '.docx';

        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin template FR-011.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $xml = $zip->getFromName('word/document.xml');
        if (!$xml) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        @$dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        Carbon::setLocale('id');
        $tanggalPelaksanaan = $notulen->tanggal ? Carbon::parse($notulen->tanggal)->translatedFormat('d F Y') : '-';
        $hariPelaksanaan = $notulen->tanggal ? Carbon::parse($notulen->tanggal)->translatedFormat('l') : '';
        $tanggalBerlakuFormatted = $notulen->tanggal_berlaku
            ? Carbon::parse($notulen->tanggal_berlaku)->translatedFormat('d F Y')
            : ($notulen->tanggal_berlaku ?: '20 Januari 2022');
        $waktuPelaksanaan = $notulen->waktu_mulai
            ? "{$notulen->waktu_mulai} - {$notulen->waktu_selesai} " . ($notulen->zona_waktu ?: 'WIB')
            : '-';

        $tables = $xpath->query('//w:tbl');
        if ($tables->length >= 1) {
            $this->fillKopTable0($xpath, $dom, $tables->item(0), $notulen, $tanggalBerlakuFormatted);
        }

        $this->fillParagraphPlaceholdersAndTte($zip, $dom, $xpath, $notulen, $tanggalPelaksanaan);
        $this->fillAllTables($xpath, $dom, $tables, $notulen, $hariPelaksanaan, $tanggalPelaksanaan, $waktuPelaksanaan);

        foreach ($xpath->query('//w:sectPr/w:headerReference|//w:sectPr/w:footerReference') as $ref) {
            $ref->parentNode->removeChild($ref);
        }

        $zip->addFromString('word/header1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>');
        $zip->addFromString('word/footer1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>');
        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }

    private function fillKopTable0(DOMXPath $xpath, DOMDocument $dom, DOMElement $table0, SmkiNotulen $notulen, string $tanggalBerlakuFormatted): void
    {
        $rows0 = $xpath->query('w:tr', $table0);
        $values = [
            0 => $notulen->no_dokumen,
            1 => $notulen->no_revisi,
            2 => $tanggalBerlakuFormatted,
        ];
        foreach ($values as $idx => $val) {
            if (!empty($val) && $rows0->length > $idx) {
                $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $rows0->item($idx), 4), (string) $val);
            }
        }
    }

    private function fillParagraphPlaceholdersAndTte(ZipArchive $zip, DOMDocument $dom, DOMXPath $xpath, SmkiNotulen $notulen, string $tanggalPelaksanaan): void
    {
        $tteTargets = [];
        foreach ($xpath->query('//w:p') as $p) {
            $this->inspectAndReplaceParagraph($xpath, $p, $notulen, $tanggalPelaksanaan, $tteTargets);
        }

        foreach ($tteTargets as [$target, $nip, $nama, $displayName, $placeholder]) {
            if (!$this->insertSignerTte($zip, $dom, $xpath, $target, $nip, $nama)) {
                $this->replaceTextInNodeStrict($xpath, $target, $placeholder, '(' . $displayName . ')');
                $this->appendNipLine($dom, $xpath, $target, $nip);
            }
        }
    }

    private function inspectAndReplaceParagraph(DOMXPath $xpath, DOMElement $p, SmkiNotulen $notulen, string $tanggalPelaksanaan, array &$tteTargets): void
    {
        $pText = $p->textContent;
        if (str_contains($pText, 'Meeting :') || str_contains($pText, 'Meeting:')) {
            $this->replaceTextInNodeStrict($xpath, $p, 'ISO 27001:2013 Management Review', $notulen->judul_rapat ?: 'ISO 27001:2013 Management Review');
        }
        if (str_contains($pText, 'Hasil rapat management review ini akan diperiksa statusnya') && !empty($notulen->tindak_lanjut)) {
            $this->replaceTextInNodeStrict($xpath, $p, 'Hasil rapat management review ini akan diperiksa statusnya pada rapat berikutnya yang pelaksanaannya akan ditentukan kemudian.', $notulen->tindak_lanjut);
        }
        if (str_contains($pText, 'Bandung,') && (str_contains($pText, '202..') || str_contains($pText, '……'))) {
            $this->replaceTextInNodeStrict($xpath, $p, '……………… 202..', $tanggalPelaksanaan);
        }
        if (str_contains($pText, '(Notulis)')) {
            $tteTargets['notulis'] = [$p, (string) ($notulen->notulis_nip ?? ''), (string) $notulen->notulis, $notulen->notulis ?: 'Notulis', '(Notulis)'];
        }
        if (str_contains($pText, '(…………………………………….)')) {
            $tteTargets['koordinator'] = [$p, (string) ($notulen->koordinator_nip ?? ''), (string) $notulen->koordinator_smki, $notulen->koordinator_smki ?: '…………………………………….', '(…………………………………….)'];
        }
    }

    private function fillAllTables(DOMXPath $xpath, DOMDocument $dom, $tables, SmkiNotulen $notulen, string $hariPelaksanaan, string $tanggalPelaksanaan, string $waktuPelaksanaan): void
    {
        if ($tables->length >= 2) {
            $table1 = $tables->item(1);
            $rows1 = $xpath->query('w:tr', $table1);
            if ($rows1->length >= 2) {
                $templateRow = $rows1->item(1)->cloneNode(true);
                $this->clearTableRowsFromIndex($table1, $rows1, 1);
                $this->populatePesertaRows($xpath, $dom, $table1, $templateRow, $notulen->pesertas()->get());
            }
        }

        if ($tables->length >= 3) {
            $rows2 = $xpath->query('w:tr', $tables->item(2));
            if ($rows2->length >= 2) {
                $dataRow = $rows2->item(1);
                $tanggalDisplay = $hariPelaksanaan ? "{$hariPelaksanaan}, {$tanggalPelaksanaan}" : $tanggalPelaksanaan;
                $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $dataRow, 0), $tanggalDisplay);
                $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $dataRow, 1), $waktuPelaksanaan);
                $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $dataRow, 2), $notulen->tempat ?: '-');
            }
        }

        if ($tables->length >= 4 && !empty($notulen->tujuan)) {
            $rows3 = $xpath->query('w:tr', $tables->item(3));
            if ($rows3->length >= 1) {
                $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $rows3->item(0), 1), $notulen->tujuan);
            }
        }

        $agendas = $notulen->agendas()->orderBy('nomor_agenda')->get();
        if ($tables->length >= 5 && $agendas->isNotEmpty()) {
            $table4 = $tables->item(4);
            $rows4 = $xpath->query('w:tr', $table4);
            if ($rows4->length >= 1) {
                $firstRow = $rows4->item(0)->cloneNode(true);
                $this->clearTableRowsFromIndex($table4, $rows4, 0);
                $this->populateReviewAgendaRows($xpath, $dom, $table4, $firstRow, $agendas);
            }
        }

        if ($tables->length >= 6) {
            $table5 = $tables->item(5);
            $rows5 = $xpath->query('w:tr', $table5);
            if ($rows5->length >= 2) {
                $templateRow = $rows5->item(1)->cloneNode(true);
                $this->clearTableRowsFromIndex($table5, $rows5, 1);
                $this->populatePembahasanAgendaRows($xpath, $dom, $table5, $templateRow, $agendas);
            }
        }
    }

    private function populatePesertaRows(DOMXPath $xpath, DOMDocument $dom, DOMElement $table, DOMElement $templateRow, $pesertas): void
    {
        foreach ($pesertas as $idx => $pItem) {
            $newRow = $templateRow->cloneNode(true);
            $table->appendChild($newRow);
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $newRow, 0), (string) ($idx + 1));
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $newRow, 1), $pItem->nama ?: '');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $newRow, 2), $pItem->jabatan ?: '');
        }
    }

    private function populateReviewAgendaRows(DOMXPath $xpath, DOMDocument $dom, DOMElement $table, DOMElement $firstRow, $agendas): void
    {
        foreach ($agendas as $idx => $ag) {
            $currentRow = $firstRow->cloneNode(true);
            $table->appendChild($currentRow);
            $cells = $xpath->query('w:tc', $currentRow);
            if ($cells->length < 3) {
                continue;
            }
            $this->setCellStrictText($xpath, $dom, $cells->item(0), $idx > 0 ? '' : 'Review Agenda :');
            $this->setCellStrictText($xpath, $dom, $cells->item(1), ($ag->nomor_agenda ?: ($idx + 1)) . '.');
            $this->setCellStrictText($xpath, $dom, $cells->item(2), $ag->agenda_item ?: '');
        }
    }

    private function populatePembahasanAgendaRows(DOMXPath $xpath, DOMDocument $dom, DOMElement $table, DOMElement $templateRow, $agendas): void
    {
        foreach ($agendas as $idx => $ag) {
            $tglSelesai = $ag->tgl_penyelesaian ? Carbon::parse($ag->tgl_penyelesaian)->translatedFormat('d F Y') : '-';
            $currentRow = $templateRow->cloneNode(true);
            $table->appendChild($currentRow);

            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 0), (string) ($ag->nomor_agenda ?: ($idx + 1)));
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 1), $ag->agenda_item ?: '-');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 2), $ag->clause_iso ?: 'Clause 9.3');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 3), $ag->outcomes ?: '-');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 4), $ag->actions_output ?: '-');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 5), $ag->pic ?: '-');
            $this->setCellStrictText($xpath, $dom, $this->getCellByIndex($xpath, $currentRow, 6), $tglSelesai);
        }
    }
}
