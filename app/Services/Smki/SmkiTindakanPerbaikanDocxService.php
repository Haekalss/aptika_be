<?php

namespace App\Services\Smki;

use App\Models\SmkiTindakanPerbaikan;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Smki\Concerns\TindakanPerbaikanDocxHelpersTrait;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class SmkiTindakanPerbaikanDocxService
{
    use FillsDocxTemplate;
    use TindakanPerbaikanDocxHelpersTrait;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function generateDocx(SmkiTindakanPerbaikan $report): string
    {
        $template = resource_path('templates/FR-009 Form Tindakan Perbaikan dan Pencegahan.docx');
        if (!is_file($template)) {
            throw new RuntimeException('Template resmi FR-009 belum tersedia di server.');
        }

        $directory = storage_path('app/private/fr009-exports/' . Str::uuid());
        File::ensureDirectoryExists($directory, 0700);
        $output = $directory . '/FR-009.docx';
        $zip = new ZipArchive;
        $opened = false;

        try {
            if (!copy($template, $output) || $zip->open($output) !== true) {
                throw new RuntimeException('Gagal membuka salinan template FR-009.');
            }
            $opened = true;
            $this->fillHeader1($zip, $report);
            $this->fillDocumentBody($zip, $report);
            $this->updatePageCount($zip);
            if (!$zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan DOCX.');
            }
            $opened = false;

            return $output;
        } catch (Throwable $exception) {
            if ($opened) {
                $zip->close();
            }
            File::deleteDirectory($directory);
            throw $exception;
        }
    }

    private function fillHeader1(ZipArchive $zip, SmkiTindakanPerbaikan $report): void
    {
        $header = $this->parseXml($zip->getFromName('word/header1.xml'));
        $headerXpath = $this->xpath($header);
        $metadata = [
            $report->nomor_dokumen ?? SmkiTindakanPerbaikan::TEMPLATE['code'],
            $report->nomor_revisi ?? SmkiTindakanPerbaikan::TEMPLATE['revision'],
            $this->formatDate($report->tanggal_berlaku ?? SmkiTindakanPerbaikan::TEMPLATE['effective_date']),
        ];
        foreach ($metadata as $index => $value) {
            $row = $index + 1;
            $this->writeParagraph($header, $headerXpath, $headerXpath->query("/w:hdr/w:tbl/w:tr[$row]/w:tc[last()]/w:p[1]")->item(0), ': ' . $value);
        }
        if (!$zip->addFromString('word/header1.xml', $header->saveXML())) {
            throw new RuntimeException('Gagal menyimpan identitas dokumen DOCX.');
        }
    }

    private function fillDocumentBody(ZipArchive $zip, SmkiTindakanPerbaikan $report): void
    {
        $dom = $this->parseXml($zip->getFromName('word/document.xml'));
        $xpath = $this->xpath($dom);
        $tables = $xpath->query('/w:document/w:body/w:tbl');
        if ($tables->length !== 2) {
            throw new RuntimeException('Struktur template FR-009 berubah.');
        }

        $this->fillTopParagraphs($dom, $xpath, $report);
        $this->fillSources($dom, $xpath, $tables->item(0), $report);

        $rows = iterator_to_array($xpath->query('w:tr', $tables->item(1)));
        if (count($rows) !== 10) {
            throw new RuntimeException('Tabel isi template FR-009 tidak valid.');
        }
        $this->fillNarrative($dom, $xpath, $rows[0], $report->deskripsi);
        $this->fillNarrative($dom, $xpath, $rows[2], $report->akar_masalah);
        $this->fillNarrative($dom, $xpath, $rows[8], $report->catatan_verifikasi);
        $this->replaceMinorStatusText($xpath, $rows[1], $report->status_temuan ?? '');

        $items = $report->items->sortBy('urutan')->values();
        $this->fillActions($dom, $xpath, $rows[4], $items->where('jenis', 'koreksi')->values());
        $this->fillActions($dom, $xpath, $rows[6], $items->where('jenis', 'tindakan_korektif')->values());

        $verificationCells = $xpath->query('w:tc', $rows[7]);
        $this->fillDecision($dom, $xpath, $verificationCells->item(1), $report->verifikasi);
        $this->appendValue($dom, $xpath, $xpath->query('w:p', $verificationCells->item(2))->item(0), $this->formatDate($report->tanggal_verifikasi));

        $signatureCells = $xpath->query('w:tc', $rows[9]);
        $audit = count(array_intersect($report->sumber_codes ?? [], ['audit_internal', 'audit_eksternal'])) > 0;
        if ($signatureCells->length > 0) {
            $this->fillSignatureBlock($zip, $dom, $xpath, $signatureCells->item(0), $audit ? ($report->auditor_nama ?? '') : '');
        }
        if ($signatureCells->length > 1) {
            $this->fillSignatureBlock($zip, $dom, $xpath, $signatureCells->item(1), $report->atasan_nama ?? '');
        }

        if (!$zip->addFromString('word/document.xml', $dom->saveXML())) {
            throw new RuntimeException('Gagal menyimpan isi DOCX.');
        }
    }

    private function fillTopParagraphs(DOMDocument $dom, DOMXPath $xpath, SmkiTindakanPerbaikan $report): void
    {
        $paragraphs = $xpath->query('/w:document/w:body/w:p');
        $values = [
            $report->nomor_laporan,
            $report->area,
            $this->formatDate($report->tanggal_laporan),
            $report->diajukan_kepada_nama,
            $report->dilaporkan_oleh_nama,
        ];
        foreach ($values as $index => $value) {
            $paragraph = $paragraphs->item($index);
            if (!$paragraph instanceof DOMElement) {
                throw new RuntimeException('Identitas laporan pada template FR-009 tidak valid.');
            }
            $this->appendValue($dom, $xpath, $paragraph, $value);
        }
    }

    private function replaceMinorStatusText(DOMXPath $xpath, DOMNode $row, string $statusTemuan): void
    {
        foreach ($xpath->query('.//w:t', $row) as $text) {
            if (str_contains($text->textContent, 'Minor')) {
                $text->nodeValue = str_replace('Minor', $statusTemuan, $text->textContent);
            }
        }
    }

    private function fillSources(DOMDocument $dom, DOMXPath $xpath, DOMNode $table, SmkiTindakanPerbaikan $report): void
    {
        $codes = [
            ['audit_internal', 'laporan_insiden'],
            ['audit_eksternal', 'usulan_saran'],
            ['pengukuran_pemantauan', 'lainnya'],
        ];
        $rows = $xpath->query('w:tr', $table);
        if ($rows->length !== 4) {
            throw new RuntimeException('Pilihan sumber pada template FR-009 tidak valid.');
        }
        foreach ($codes as $rowIndex => $rowCodes) {
            $cells = $xpath->query('w:tc', $rows->item($rowIndex + 1));
            foreach ($rowCodes as $column => $code) {
                $selected = in_array($code, $report->sumber_codes ?? [], true);
                $this->writeParagraph($dom, $xpath, $xpath->query('w:p', $cells->item($column * 2))->item(0), $selected ? 'X' : '');
            }
        }
        if (in_array('lainnya', $report->sumber_codes ?? [], true)) {
            $otherCell = $xpath->query('w:tc', $rows->item(3))->item(3);
            $this->writeParagraph($dom, $xpath, $xpath->query('w:p', $otherCell)->item(0), 'Lain-lain: ' . ($report->sumber_lainnya ?? ''));
        }
    }

    private function fillNarrative(DOMDocument $dom, DOMXPath $xpath, DOMNode $row, ?string $value): void
    {
        $cell = $xpath->query('w:tc', $row)->item(0);
        $this->writeParagraph($dom, $xpath, $xpath->query('w:p', $cell)->item(1), $value);
    }

    private function fillActions(DOMDocument $dom, DOMXPath $xpath, DOMNode $templateRow, Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }
        foreach ($items as $index => $item) {
            $row = $templateRow->cloneNode(true);
            $cells = $xpath->query('w:tc', $row);
            $values = [(string) ($index + 1), $item->uraian, $item->pic_nama, $this->formatDate($item->batas_waktu)];
            foreach ($values as $column => $value) {
                $paragraph = $xpath->query('w:p', $cells->item($column))->item(0);
                $minimumLines = 1 + $xpath->query('.//w:br', $paragraph)->length;
                $value = (string) ($value ?? '');
                $value .= str_repeat("\n", max(0, $minimumLines - count(preg_split('/\r\n|\r|\n/', $value))));
                $this->writeParagraph($dom, $xpath, $paragraph, $value);
            }
            $templateRow->parentNode->insertBefore($row, $templateRow);
        }
        $templateRow->parentNode->removeChild($templateRow);
    }

    private function fillDecision(DOMDocument $dom, DOMXPath $xpath, DOMNode $cell, ?string $decision): void
    {
        $unselected = $decision === 'Open' ? 'Close' : ($decision === 'Close' ? 'Open' : null);
        foreach ($xpath->query('.//w:r', $cell) as $run) {
            $this->applyDecisionStrike($dom, $xpath, $run, $unselected);
        }
    }

    private function applyDecisionStrike(DOMDocument $dom, DOMXPath $xpath, DOMNode $run, ?string $unselected): void
    {
        $properties = $xpath->query('w:rPr', $run)->item(0);
        foreach (iterator_to_array($xpath->query('w:rPr/w:strike', $run)) as $strike) {
            $strike->parentNode->removeChild($strike);
        }
        if ($unselected && str_contains($run->textContent, $unselected)) {
            if (!$properties) {
                $properties = $dom->createElementNS(self::W, 'w:rPr');
                $run->insertBefore($properties, $run->firstChild);
            }
            $properties->appendChild($dom->createElementNS(self::W, 'w:strike'));
        }
    }
}
