<?php

namespace App\Services;

use App\Models\LaporanKerusakanDataCenter;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\LaporanKerusakanDocxTrait;
use Carbon\Carbon;
use Exception;
use ZipArchive;

class SmkiLaporanKerusakanDocxService
{
    use FillsDocxTemplate;
    use LaporanKerusakanDocxTrait;

    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            resource_path('templates/FR-024 Formulir Laporan Kerusakan.docx'),
            base_path('resources/templates/FR-024 Formulir Laporan Kerusakan.docx'),
            base_path('../FR-024 Formulir Laporan Kerusakan, GangguanInsiden Perangkat Fasilitas Data Center.docx'),
            'd:/TUGAS/SEMESTER 7/Diskominfo/Develop/FR-024 Formulir Laporan Kerusakan, GangguanInsiden Perangkat Fasilitas Data Center.docx',
            storage_path('app/templates/FR-024 Formulir Laporan Kerusakan.docx'),
        ], 'FR-024');
    }

    public function generateSingleDocx(LaporanKerusakanDataCenter $laporan, array $meta = []): string
    {
        $safeNum = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $laporan->nomor_laporan ?: 'FR-024');
        $outputPath = $this->prepareOutputCopy('FR-024_' . $safeNum . '_' . uniqid() . '.docx');

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $xpath = $this->docxXPath($dom);
        $info = $this->buildSingleSignersMeta($laporan, $meta);

        $this->populateDocument(
            $zip,
            $dom,
            $xpath,
            [$laporan],
            $info['disusun_nama'],
            $info['disusun_nip'],
            $info['mengetahui_nama'],
            $info['mengetahui_nip'],
            $info['tanggal_ttd'],
            $info['doc_meta']
        );

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }

    public function generateBatchDocx($laporans, array $meta = []): string
    {
        $outputPath = $this->prepareOutputCopy('FR-024_Laporan_Kerusakan_' . date('Ymd_His') . '_' . uniqid() . '.docx');

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $dom = $this->loadPart($zip, 'word/document.xml');
        if (!$dom) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $xpath = $this->docxXPath($dom);
        $firstReport = (is_iterable($laporans) && count($laporans) > 0) ? $laporans[0] : null;

        $this->populateDocument(
            $zip,
            $dom,
            $xpath,
            $laporans,
            $meta['disusun_nama'] ?? ($meta['disusun'] ?? '……………………………….'),
            $meta['disusun_nip'] ?? '',
            $meta['mengetahui_nama'] ?? ($meta['mengetahui'] ?? '……………………………….'),
            $meta['mengetahui_nip'] ?? '',
            $meta['tanggal'] ?? Carbon::now()->locale('id')->translatedFormat('d F Y'),
            $this->resolveDocMeta($meta, $firstReport)
        );

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $outputPath;
    }

    private function prepareOutputCopy(string $filename): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $outputPath = $tempDir . '/' . $filename;
        if (!copy(self::getTemplatePath(), $outputPath)) {
            throw new Exception('Gagal menyalin template FR-024.');
        }

        return $outputPath;
    }
}
