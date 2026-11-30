<?php

namespace App\Services;

use App\Models\SmkiPemeriksaanCctv;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Concerns\InsertsTteImage;
use App\Services\Traits\PemeriksaanCctvDocxHelpersTrait;
use Exception;
use ZipArchive;

class SmkiPemeriksaanCctvDocxService
{
    use FillsDocxTemplate;
    use InsertsTteImage;
    use PemeriksaanCctvDocxHelpersTrait;

    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            resource_path('templates/FR-037 Formulir Checklist Monitoring CCTV.docx'),
            base_path('resources/templates/FR-037 Formulir Checklist Monitoring CCTV.docx'),
            storage_path('app/templates/FR-037 Formulir Checklist Monitoring CCTV.docx'),
        ], 'FR-037 Formulir Checklist Monitoring CCTV.docx');
    }

    /**
     * Generate dokumen FR-037 untuk satu sesi pemeriksaan.
     *
     * @param array $options ['no_dokumen', 'no_revisi', 'tanggal_berlaku']
     */
    public function generateDocx(SmkiPemeriksaanCctv $pemeriksaan, array $options = []): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $outputPath = $tempDir . '/FR-037_generated_' . uniqid() . '.docx';
        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-037.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak memiliki word/document.xml.');
        }

        $xpath = $this->docxXPath($dom);
        $table = $xpath->query('//w:body/w:tbl')->item(0);
        $rows = $table ? $xpath->query('w:tr', $table) : null;
        if (!$rows || $rows->length < 9) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-037 tidak valid.');
        }

        $this->fillPemeriksaanKopAndInfo($dom, $xpath, $rows, $pemeriksaan, $options);
        $this->fillPemeriksaanItems($dom, $xpath, $table, $rows, $pemeriksaan);
        $this->applyCctvSignerSection($zip, $dom, $xpath, $pemeriksaan);

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }
}
