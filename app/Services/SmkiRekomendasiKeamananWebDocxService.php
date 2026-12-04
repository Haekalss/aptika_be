<?php

namespace App\Services;

use App\Models\SmkiRekomendasiKeamananWeb;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use DOMElement;
use Exception;
use ZipArchive;

class SmkiRekomendasiKeamananWebDocxService
{
    /**
     * Dapatkan path master template FR-041 DOCX.
     */
    public static function getTemplatePath(): string
    {
        $possiblePaths = [
            resource_path('templates/FR-041 Formulir Rekomendasi Minimum Keamanan Aplikasi SPBE berbasis Web.docx'),
            base_path('resources/templates/FR-041 Formulir Rekomendasi Minimum Keamanan Aplikasi SPBE berbasis Web.docx'),
            'c:/restu/intern 1/New folder/FR-041 Formulir Rekomendasi Minimum Keamanan Aplikasi SPBE berbasis Web.docx',
            'c:/restu/intern 1/FR-041 Formulir Rekomendasi Minimum Keamanan Aplikasi SPBE berbasis Web.docx',
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception('Template dokumen FR-041 tidak ditemukan.');
    }

    /**
     * Generate file DOCX terisi berdasarkan model SmkiRekomendasiKeamananWeb.
     *
     * @param SmkiRekomendasiKeamananWeb $form
     * @return string Path file sementara (temporary docx file)
     */
    public function generateDocx(SmkiRekomendasiKeamananWeb $form): string
    {
        $templatePath = self::getTemplatePath();

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeName   = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $form->nama_aplikasi);
        $outputPath = $tempDir . '/FR-041_' . $safeName . '_' . uniqid() . '.docx';

        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-041.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX untuk diedit.');
        }

        $xml = $zip->getFromName('word/document.xml');
        if (!$xml) {
            $zip->close();
            throw new Exception('Format dokumen tidak valid: word/document.xml tidak ditemukan.');
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput       = false;
        @$dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $tables = $xpath->query('//w:tbl');
        if ($tables->length < 2) {
            $zip->close();
            throw new Exception('Struktur tabel dokumen FR-041 tidak sesuai.');
        }

        // ===================================================================
        // 1. ISI TABEL 0: HEADER (Nama Instansi, Nama Aplikasi, PIC, Jabatan, Tanggal)
        // ===================================================================
        $tblHeader = $tables->item(0);
        $headerRows = $xpath->query('.//w:tr', $tblHeader);

        $headerValues = [
            0 => $form->nama_instansi,
            1 => $form->nama_aplikasi,
            2 => $form->pic,
            3 => $form->jabatan ?? '-',
            4 => $form->tanggal_penilaian ? Carbon::parse($form->tanggal_penilaian)->translatedFormat('d F Y') : '-',
        ];

        foreach ($headerValues as $rowIndex => $val) {
            if ($rowIndex < $headerRows->length) {
                $tr = $headerRows->item($rowIndex);
                $cells = $xpath->query('.//w:tc', $tr);
                if ($cells->length >= 3) {
                    $valCell = $cells->item(2);
                    $this->setCellText($dom, $xpath, $valCell, (string) $val);
                }
            }
        }

        // ===================================================================
        // 2. ISI TABEL 1: 75 CHECKLIST (Done/Not Done/N/A dan Evidence)
        // ===================================================================
        $tblChecklist = $tables->item(1);
        $checkRows = $xpath->query('.//w:tr', $tblChecklist);

        // Ambil data checklist dari DB yang diindeks berdasarkan kategori_kode + nomor_butir
        $dbChecklists = $form->checklists->keyBy(function ($item) {
            return $item->kategori_kode . '_' . $item->nomor_butir;
        });

        $currentCatCode = '';

        foreach ($checkRows as $tr) {
            $cells = $xpath->query('.//w:tc', $tr);
            if ($cells->length === 2) {
                // Header Kategori (misal 'A' dan 'Autentikasi')
                $firstText = trim($cells->item(0)->textContent);
                if (strlen($firstText) === 1 && ctype_alpha($firstText)) {
                    $currentCatCode = strtoupper($firstText);
                }
            } elseif ($cells->length >= 4) {
                // Baris butir rekomendasi
                $numText = trim($cells->item(0)->textContent);
                if ($numText === '' && $cells->length >= 5) {
                    $numText = trim($cells->item(1)->textContent);
                    $checklistCell = $cells->item(3);
                    $evidenceCell = $cells->item(4);
                } else {
                    $checklistCell = $cells->item(2);
                    $evidenceCell = $cells->item(3);
                }

                if (is_numeric($numText)) {
                    $key = $currentCatCode . '_' . (int) $numText;
                    $dbItem = $dbChecklists->get($key);

                    if ($dbItem) {
                        $status = $dbItem->status; // 'Done', 'Not Done', 'N/A'
                        $evidence = $dbItem->evidence ?? '';

                        // Perbarui tanda centang checkbox pada sel Checklist Penerapan
                        $this->updateChecklistPills($dom, $xpath, $checklistCell, $status);

                        // Perbarui teks Evidence
                        if (!empty($evidence)) {
                            $this->setCellText($dom, $xpath, $evidenceCell, $evidence);
                        }
                    }
                }
            }
        }

        // Simpan kembali XML ke zip docx
        $zip->addFromString('word/document.xml', $dom->saveXML());

        // ===================================================================
        // 3. MODIFIKASI word/header1.xml (Kop Dokumen: No. Dokumen, No. Revisi, Tanggal Berlaku)
        // ===================================================================
        $headerXml = $zip->getFromName('word/header1.xml');
        if ($headerXml) {
            $domHeader = new DOMDocument();
            $domHeader->preserveWhiteSpace = true;
            $domHeader->formatOutput       = false;
            @$domHeader->loadXML($headerXml);

            $xpathHeader = new DOMXPath($domHeader);
            $xpathHeader->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $headerRows = $xpathHeader->query('//w:tr');
            if ($headerRows->length >= 3) {
                // Row 0 -> No Dokumen (Ganti t pertama dengan nomor dokumen, kosongkan t sisanya agar styling & font size asli tetap utuh)
                $cellsRow0 = $xpathHeader->query('.//w:tc', $headerRows->item(0));
                if ($cellsRow0->length >= 5) {
                    $this->updateCellPreservingStyle($xpathHeader, $cellsRow0->item(4), $form->no_dokumen ?? 'FR-041/KOM.03.05/SANDIKAMI');
                }

                // Row 1 -> No Revisi
                $cellsRow1 = $xpathHeader->query('.//w:tc', $headerRows->item(1));
                if ($cellsRow1->length >= 5) {
                    $this->updateCellPreservingStyle($xpathHeader, $cellsRow1->item(4), $form->no_revisi ?? '0.0');
                }

                // Row 2 -> Tanggal Berlaku
                $cellsRow2 = $xpathHeader->query('.//w:tc', $headerRows->item(2));
                if ($cellsRow2->length >= 5) {
                    $tglFormatted = $form->tanggal_berlaku ? Carbon::parse($form->tanggal_berlaku)->translatedFormat('d F Y') : '14 Oktober 2022';
                    $this->updateCellPreservingStyle($xpathHeader, $cellsRow2->item(4), $tglFormatted);
                }
            }

            $zip->addFromString('word/header1.xml', $domHeader->saveXML());
        }

        $zip->close();

        return $outputPath;
    }

    /**
     * Update teks kotak checklist (□ -> ☑ atau tetap □).
     */
    protected function updateChecklistPills(DOMDocument $dom, DOMXPath $xpath, DOMElement $tc, string $status): void
    {
        $paragraphs = $xpath->query('.//w:p', $tc);
        foreach ($paragraphs as $p) {
            $pText = $p->textContent;
            $isTarget = false;

            if (str_contains($pText, 'Done') && !str_contains($pText, 'Not Done')) {
                $isTarget = ($status === 'Done');
            } elseif (str_contains($pText, 'Not Done')) {
                $isTarget = ($status === 'Not Done');
            } elseif (str_contains($pText, 'N/A')) {
                $isTarget = ($status === 'N/A');
            }

            // Ganti karakter checkbox dalam run text (w:t) dan pastikan font-nya mendukung
            $runs = $xpath->query('.//w:r', $p);
            foreach ($runs as $r) {
                $textNodes = $xpath->query('.//w:t', $r);
                foreach ($textNodes as $t) {
                    $val = trim($t->nodeValue);
                    if ($val === '□' || $val === '☑' || $val === '[ ]' || $val === '[x]' || $val === 'x' || $val === 'þ' || $val === 'o') {
                        if ($isTarget) {
                            $t->nodeValue = '☑';
                            // Ubah font run dari Wingdings ke Arial/MS Gothic/Segoe UI Symbol agar karakter ☑ (U+2611) tampil sempurna
                            $rPr = $xpath->query('.//w:rPr', $r)->item(0);
                            if ($rPr) {
                                $rFonts = $xpath->query('.//w:rFonts', $rPr)->item(0);
                                if ($rFonts) {
                                    $rFonts->setAttribute('w:ascii', 'Segoe UI Symbol');
                                    $rFonts->setAttribute('w:hAnsi', 'Segoe UI Symbol');
                                    $rFonts->setAttribute('w:cs', 'Segoe UI Symbol');
                                }
                            }
                        } else {
                            $t->nodeValue = '□';
                            $rPr = $xpath->query('.//w:rPr', $r)->item(0);
                            if ($rPr) {
                                $rFonts = $xpath->query('.//w:rFonts', $rPr)->item(0);
                                if ($rFonts) {
                                    $rFonts->setAttribute('w:ascii', 'Segoe UI Symbol');
                                    $rFonts->setAttribute('w:hAnsi', 'Segoe UI Symbol');
                                    $rFonts->setAttribute('w:cs', 'Segoe UI Symbol');
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Update teks dalam sel tabel dengan mempertahankan styling run (<w:rPr>, ukuran font, font family) bawaan template asli.
     */
    protected function updateCellPreservingStyle(DOMXPath $xpath, DOMElement $tc, string $text): void
    {
        $textNodes = $xpath->query('.//w:t', $tc);
        if ($textNodes->length > 0) {
            // Isi teks baru pada text node pertama yang memiliki styling asli (w:sz="16" = 8pt Arial dsb)
            $textNodes->item(0)->nodeValue = $text;
            // Kosongkan text node selebihnya agar tidak menduplikasi teks
            for ($i = 1; $i < $textNodes->length; $i++) {
                $textNodes->item($i)->nodeValue = '';
            }
        }
    }

    /**
     * Set teks dalam sel tabel.
     */
    protected function setCellText(DOMDocument $dom, DOMXPath $xpath, DOMElement $tc, string $text): void
    {
        $firstP = $xpath->query('.//w:p', $tc)->item(0);
        if (!$firstP) {
            $firstP = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:p');
            $tc->appendChild($firstP);
        }

        // Hapus text node lama
        $rNodes = $xpath->query('.//w:r', $firstP);
        foreach ($rNodes as $r) {
            $firstP->removeChild($r);
        }

        $r = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
        $t = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
        $t->nodeValue = htmlspecialchars($text, ENT_XML1, 'UTF-8');
        $r->appendChild($t);
        $firstP->appendChild($r);
    }
}

