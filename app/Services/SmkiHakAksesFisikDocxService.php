<?php

namespace App\Services;

use App\Models\SmkiHakAksesFisik;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\HakAksesFisikDocxHelpersTrait;
use Exception;
use ZipArchive;

class SmkiHakAksesFisikDocxService
{
    use FillsDocxTemplate;
    use HakAksesFisikDocxHelpersTrait;

    public function __construct(
        private ?TteResolverService $tteResolver = null
    ) {
    }

    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            resource_path('templates/FR-019 Formulir Hak Akses Fisik.docx'),
            base_path('resources/templates/FR-019 Formulir Hak Akses Fisik.docx'),
            'd:/DISKOMINFO/FR-019 Formulir Hak Akses Fisik.docx',
            'D:/DISKOMINFO/aptika_be/resources/templates/FR-019 Formulir Hak Akses Fisik.docx',
        ], 'FR-019');
    }

    /**
     * Generate file DOCX terisi berdasarkan model SmkiHakAksesFisik.
     */
    public function generateDocx(SmkiHakAksesFisik $form): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $form->nama_pemohon ?: 'Pemohon');
        $outputPath = $tempDir . '/FR-019_' . $safeName . '_' . uniqid() . '.docx';

        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-019.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX FR-019 untuk diedit.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $xp = $this->docxXPath($dom);
        $pMap = $this->buildParagraphMap($xp);
        $this->fillHakAksesParagraphs($zip, $dom, $xp, $pMap, $form);

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }
}
