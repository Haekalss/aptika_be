<?php

namespace App\Services;

use App\Models\SmkiEvaluasiKepatuhan;
use App\Services\Concerns\InsertsTteImage;
use App\Services\Traits\EvaluasiKepatuhanDocxHelpersTrait;
use DOMDocument;
use DOMXPath;
use Exception;
use ZipArchive;

class SmkiEvaluasiKepatuhanDocxService
{
    use InsertsTteImage;
    use EvaluasiKepatuhanDocxHelpersTrait;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function getTemplatePath(): string
    {
        $possiblePaths = [
            resource_path('templates/FR-044 Formulir Evaluasi Kepatuhan.docx'),
            base_path('resources/templates/FR-044 Formulir Evaluasi Kepatuhan.docx'),
            storage_path('app/templates/FR-044 Formulir Evaluasi Kepatuhan.docx'),
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception('Template dokumen FR-044 Formulir Evaluasi Kepatuhan.docx tidak ditemukan di server.');
    }

    private function formatTanggalIndo($date): string
    {
        if (!$date) {
            return '';
        }
        $ts = strtotime((string) $date);
        if (!$ts) {
            return (string) $date;
        }
        return (int) date('j', $ts) . ' ' . self::MONTHS[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }

    public function generateDocx(SmkiEvaluasiKepatuhan $evaluasi, array $options = []): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $outputPath = $tempDir . '/FR-044_generated_' . uniqid() . '.docx';
        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-044.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $headerValues = [
            0 => $options['no_dokumen'] ?? null,
            1 => $options['no_revisi'] ?? null,
            2 => $options['tanggal_berlaku'] ?? null,
        ];

        $this->populateHeaderParts($zip, $headerValues);

        $xml = $zip->getFromName('word/document.xml');
        if (!$xml) {
            $zip->close();
            throw new Exception('Format dokumen tidak memiliki word/document.xml.');
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        @$dom->loadXML($xml);
        $xpath = $this->xpath($dom);

        $bodyTables = $xpath->query('//w:body/w:tbl');
        if ($bodyTables->length >= 2) {
            $this->fillKopTable($dom, $xpath, $bodyTables->item(0), $headerValues);
            $table = $bodyTables->item(1);
        } else {
            $table = $bodyTables->item(0);
        }

        if (!$table) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-044 tidak valid.');
        }
        $this->populateEvaluasiItemsTable($dom, $xpath, $table, $evaluasi, $zip);

        $this->fillSignatureLine($dom, $xpath, 'Ditandatangani di', (string) ($evaluasi->ditandatangani_di ?? ''));
        $this->fillSignatureLine($dom, $xpath, 'Tanggal', $this->formatTanggalIndo($evaluasi->tanggal_ttd));
        $this->populateSignerBlock($zip, $dom, $xpath, $evaluasi);

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }

    private function populateHeaderParts(ZipArchive $zip, array $headerValues): void
    {
        foreach (['word/header1.xml', 'word/header2.xml'] as $headerPart) {
            $hXml = $zip->getFromName($headerPart);
            if (!$hXml) {
                continue;
            }
            $hDom = new DOMDocument();
            $hDom->preserveWhiteSpace = true;
            @$hDom->loadXML($hXml);
            $hXp = $this->xpath($hDom);

            $hTable = $hXp->query('//w:tbl')->item(0);
            if ($hTable) {
                $this->fillKopTable($hDom, $hXp, $hTable, $headerValues);
                $zip->addFromString($headerPart, $hDom->saveXML());
            }
        }
    }

    private function populateEvaluasiItemsTable(DOMDocument $dom, DOMXPath $xpath, $table, SmkiEvaluasiKepatuhan $evaluasi, ZipArchive $zip): void
    {
        $rows = $xpath->query('w:tr', $table);
        if ($rows->length < 2) {
            $zip->close();
            throw new Exception('Template FR-044 tidak memiliki baris data acuan.');
        }

        $templateRow = $rows->item($rows->length - 1)->cloneNode(true);
        foreach ($xpath->query('w:trPr/w:trHeight', $templateRow) as $h) {
            $h->parentNode->removeChild($h);
        }
        for ($i = $rows->length - 1; $i >= 1; $i--) {
            $table->removeChild($rows->item($i));
        }

        $aligns = ['center', 'left', 'left', 'center'];
        $no = 1;
        foreach ($evaluasi->items as $item) {
            $newRow = $templateRow->cloneNode(true);
            $this->preventRowSplit($dom, $xpath, $newRow);
            $cells = $xpath->query('w:tc', $newRow);
            $data = [
                (string) $no++,
                (string) $item->dokumen_kepatuhan,
                (string) $item->deskripsi,
                (string) $item->evaluasi_status,
            ];
            for ($c = 0; $c < count($data) && $c < $cells->length; $c++) {
                $this->writeCellText($dom, $xpath, $cells->item($c), $data[$c], $aligns[$c]);
                $this->padCell($dom, $xpath, $cells->item($c));
            }
            $table->appendChild($newRow);
        }
    }

    private function populateSignerBlock(ZipArchive $zip, DOMDocument $dom, DOMXPath $xpath, SmkiEvaluasiKepatuhan $evaluasi): void
    {
        $nama = trim((string) ($evaluasi->nama_penandatangan ?? ''));
        $nip = trim((string) ($evaluasi->nip_penandatangan ?? ''));
        if ($nama === '' && $nip === '') {
            return;
        }

        $ttePath = $this->resolveTtePath($nip, $nama);
        foreach ($xpath->query('//w:p') as $p) {
            $text = trim(preg_replace('/\s+/u', ' ', $p->textContent));
            if (preg_match('/^\(\s*[….\.]+\s*\)$/u', $text)) {
                $this->applySignerToPlaceholder($zip, $dom, $xpath, $p, $ttePath, $nama, $nip);
                break;
            }
        }
    }

    private function applySignerToPlaceholder(ZipArchive $zip, DOMDocument $dom, DOMXPath $xpath, $p, ?string $ttePath, string $nama, string $nip): void
    {
        if ($ttePath !== null) {
            $imgPara = $this->tteImageParagraph($dom, 'center');
            if ($this->insertTteImage($zip, $dom, $xpath, $imgPara, $ttePath, 320)) {
                $p->parentNode->insertBefore($imgPara, $p);
                $p->parentNode->removeChild($p);
                return;
            }
        }
        $this->setNameParagraph($dom, $xpath, $p, ' (' . ($nama !== '' ? $nama : '…') . ')');
        if ($nip !== '') {
            $nipPara = $p->cloneNode(true);
            $this->setNameParagraph($dom, $xpath, $nipPara, 'NIP. ' . $nip);
            $p->parentNode->insertBefore($nipPara, $p->nextSibling);
        }
    }
}
