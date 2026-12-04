<?php

namespace App\Services;

use App\Models\SmkiFormulirHardening;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\HardeningDocxHelpersTrait;
use App\Services\Traits\HardeningDocxLayoutTrait;
use Exception;
use ZipArchive;

class SmkiHardeningDocxService
{
    use FillsDocxTemplate;
    use HardeningDocxHelpersTrait;
    use HardeningDocxLayoutTrait;

    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            'D:/1. KULIAH/NEW APTIKA TOOLS/FR-047 Formulir Hardening Pengecekan Aset/FR-047 Formulir Hardening Pengecekan Aset (1) (2).docx',
            resource_path('templates/FR-047 Formulir Hardening Pengecekan Aset.docx'),
            base_path('resources/templates/FR-047 Formulir Hardening Pengecekan Aset.docx'),
            storage_path('app/templates/FR-047 Formulir Hardening Pengecekan Aset.docx'),
        ], 'FR-047');
    }

    public function generateDocx(SmkiFormulirHardening $form): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeDoc = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $form->no_dokumen);
        $outputPath = $tempDir . '/FR-047_' . $safeDoc . '_' . uniqid() . '.docx';

        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-047.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX untuk diedit.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $xpath = $this->docxXPath($dom);
        $this->configurePageLayout($xpath);

        $tables = $xpath->query('//w:tbl');
        if ($tables->length >= 1) {
            $this->fillAssetSummaryTable($xpath, $dom, $tables->item(0), $form);
        }
        if ($tables->length >= 2) {
            $this->fillChecklistTable($xpath, $dom, $tables->item(1), $form);
            $this->appendSignatureSection($zip, $dom, $xpath, $tables->item(1), $form);
        }

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $this->updateHeaderAndFooterParts($zip, $form);
        $zip->close();

        return $outputPath;
    }
}
