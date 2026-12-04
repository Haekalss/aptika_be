<?php

namespace App\Services;

use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\SmkiDocxSectionsTrait;
use Exception;
use ZipArchive;

class SmkiDocxService
{
    use FillsDocxTemplate;
    use SmkiDocxSectionsTrait;

    /**
     * Cari path template dokumen FR-017.
     */
    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            resource_path('templates/FR-017 Daftar Software Standar.docx'),
            base_path('resources/templates/FR-017 Daftar Software Standar.docx'),
            storage_path('app/templates/FR-017 Daftar Software Standar.docx'),
            base_path('storage/app/templates/FR-017 Daftar Software Standar.docx'),
            base_path('../FR-017 Daftar Software Standar.docx'),
            base_path('FR-017 Daftar Software Standar.docx'),
            'D:/1. KULIAH/NEW APTIKA TOOLS/FR-017 Daftar Software Standar.docx',
            'D:\\1. KULIAH\\NEW APTIKA TOOLS\\FR-017 Daftar Software Standar.docx',
        ], 'FR-017 Daftar Software Standar.docx');
    }

    /**
     * Generate file DOCX terisi berdasarkan data software standar.
     *
     * @param array|\Illuminate\Support\Collection $items
     * @param array $options
     * @return string Path file sementara (temporary docx file)
     */
    public function generateDocx($items, array $options = []): string
    {
        $templatePath = self::getTemplatePath();
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $outputPath = $tempDir . '/FR-017_generated_' . uniqid() . '.docx';
        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-017.');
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
        $tables = $xpath->query('//w:tbl');
        if ($tables->length < 2) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-017 tidak valid.');
        }

        $this->fillHeaderOptions($dom, $xpath, $tables->item(0), $options);

        $dataTable = $tables->item(1);
        $rows = $xpath->query('w:tr', $dataTable);
        if ($rows->length < 2) {
            $zip->close();
            throw new Exception('Struktur baris tabel FR-017 tidak memiliki baris data acuan.');
        }

        $templateRow = $this->prepareCleanTemplateRow($xpath, $dataTable, $rows);
        $groups = $this->groupItems($items);
        $this->populateSoftwareGroups($dom, $xpath, $dataTable, $templateRow, $groups);

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }
}
