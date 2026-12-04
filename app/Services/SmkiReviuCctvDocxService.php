<?php

namespace App\Services;

use App\Models\SmkiReviuCctv;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Traits\ReviuCctvDocxHelpersTrait;
use Exception;
use ZipArchive;

/**
 * Ekspor Formulir Reviu Monitoring dan Pemeliharaan CCTV (FR-038/KOM.03.05/SANDIKAMI)
 * ke .docx dengan mengisi template asli "FR-038 Formulir Reviu CCTV.docx".
 */
class SmkiReviuCctvDocxService
{
    use FillsDocxTemplate;
    use ReviuCctvDocxHelpersTrait;

    /** Jumlah baris minimum pada tabel (sesuai template: 3 baris kosong). */
    private const MIN_ROWS = 3;

    public static function getTemplatePath(): string
    {
        return self::resolveDocxTemplateStatic([
            resource_path('templates/FR-038 Formulir Reviu CCTV.docx'),
            base_path('resources/templates/FR-038 Formulir Reviu CCTV.docx'),
            storage_path('app/templates/FR-038 Formulir Reviu CCTV.docx'),
        ], 'FR-038 Formulir Reviu CCTV.docx');
    }

    /**
     * @return string Path file .docx sementara (hapus setelah dikirim)
     */
    public function generateDocx(SmkiReviuCctv $reviu, ?array $tteOverride = null): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $output = $tempDir . '/FR-038_generated_' . uniqid() . '.docx';
        if (!copy(self::getTemplatePath(), $output)) {
            throw new Exception('Gagal menyalin file template FR-038.');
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

        $table = $xp->query('//w:body/w:tbl')->item(0);
        $rows = $table ? $xp->query('w:tr', $table) : null;
        if (!$rows || $rows->length < 9) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-038 tidak valid.');
        }

        $this->fillIdentity($dom, $xp, $rows, $reviu);
        $this->fillItems($dom, $xp, $table, $reviu, self::MIN_ROWS);
        $hasTte = $this->fillTteImage($zip, $dom, $xp, $reviu, $tteOverride);
        $this->fillSignature($dom, $xp, $reviu, $tteOverride, $hasTte);
        $this->fitTablesToWidth($xp, $this->contentWidth($xp), '//w:body//w:tbl');

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        return $output;
    }
}
