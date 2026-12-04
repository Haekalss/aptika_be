<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Exception;
use ZipArchive;

class SmkiInsidenReportDocxService
{
    use \App\Services\Traits\DocxXmlManipulatorTrait;
    use \App\Services\Traits\InsidenReportDocxSectionsTrait;
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const CHECKED = 'âˆš'; // U+221A, glyph yang dipakai template FR-016

    private const UNCHECKED = 'Ã—';

    /** Hitungan kemunculan label per dokumen (di-reset tiap generate). */
    private array $takeCounts = [];

    public static function getTemplatePath(): string
    {
        $possiblePaths = [
            resource_path('templates/FR-016 Formulir Laporan Insiden.docx'),
            base_path('resources/templates/FR-016 Formulir Laporan Insiden.docx'),
            storage_path('app/templates/FR-016 Formulir Laporan Insiden.docx'),
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception('Template dokumen FR-016 Formulir Laporan Insiden.docx tidak ditemukan di server.');
    }

    /**
     * Generate DOCX FR-016 terisi untuk satu laporan insiden.
     *
     * @param object|array $item  Model SmkiInsidenReport (atau array sepadan)
     * @param array $options ['no_dokumen', 'no_revisi', 'tanggal_berlaku']
     * @return string Path file temporary docx
     */
    public function generateDocx($item, array $options = []): string
    {
        $templatePath = self::getTemplatePath();

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $outputPath = $tempDir . '/FR-016_generated_' . uniqid() . '.docx';
        if (!copy($templatePath, $outputPath)) {
            throw new Exception('Gagal menyalin file template FR-016.');
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath) !== true) {
            throw new Exception('Gagal membuka file DOCX.');
        }

        $xml = $zip->getFromName('word/document.xml');
        if (!$xml) {
            $zip->close();
            throw new Exception('Format dokumen tidak memiliki word/document.xml.');
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        @$dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);

        $this->takeCounts = [];

        $tables = $xpath->query('//w:tbl');
        if ($tables->length < 2) {
            $zip->close();
            throw new Exception('Struktur tabel dalam template FR-016 tidak valid.');
        }

        // Kop dokumen (tabel 0, nilai di sel indeks 4 tiap baris).
        $headerRows = $xpath->query('w:tr', $tables->item(0));
        if (!empty($options['no_dokumen']) && $headerRows->length > 0) {
            $this->setCellText($xpath, $dom, $headerRows->item(0), 4, $options['no_dokumen']);
        }
        if (!empty($options['no_revisi']) && $headerRows->length > 1) {
            $this->setCellText($xpath, $dom, $headerRows->item(1), 4, $options['no_revisi']);
        }
        if (!empty($options['tanggal_berlaku']) && $headerRows->length > 2) {
            $this->setCellText($xpath, $dom, $headerRows->item(2), 4, $options['tanggal_berlaku']);
        }

        $this->fillTable($xpath, $dom, $tables->item(0), $item, 1);
        $this->fillTable($xpath, $dom, $tables->item(1), $item, 2);

        $media = $this->collectMedia($item);
        $this->fillLampiran($xpath, $dom, $media);

        $zip->addFromString('word/document.xml', $dom->saveXML());

        // Sisipkan file gambar ke word/media + relasinya.
        $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
        $typesXml = $zip->getFromName('[Content_Types].xml');
        foreach ($media as $m) {
            if ($m['kind'] === 'image') {
                $zip->addFromString('word/media/' . $m['name'], file_get_contents($m['path']));
                $relsXml = $this->addImageRel($relsXml, $m);
                $typesXml = $this->ensureImageContentType(
                    $typesXml,
                    strtolower((string) pathinfo($m['name'], PATHINFO_EXTENSION))
                );
            }
        }
        $zip->addFromString('word/_rels/document.xml.rels', $relsXml);
        if ($typesXml) {
            $zip->addFromString('[Content_Types].xml', $typesXml);
        }
        $zip->close();

        return $outputPath;
    }

    /**
     * Kumpulkan lampiran: gambar (embed) vs dokumen lain (tulis nama saja).
     *
     * @return array<int, array{tipe:string,kind:string,name:string,path?:string,label:string}>
     */
    private function collectMedia($item): array
    {
        $out = [];
        foreach (['pelapor' => 'bukti_pelapor', 'pemilik' => 'bukti_pemilik'] as $tipe => $key) {
            $path = $this->text($item, $key);
            $nama = $this->text($item, $key . '_nama') ?: ($path !== '' ? basename($path) : '');
            if ($path === '') {
                continue;
            }
            $full = \Illuminate\Support\Facades\Storage::disk('public')->path($path);
            $ext = strtolower((string) pathinfo($nama !== '' ? $nama : $path, PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg'], true) && is_file($full)) {
                $out[] = [
                    'tipe' => $tipe,
                    'kind' => 'image',
                    'name' => 'fr016_' . $tipe . '_' . uniqid() . '.' . $ext,
                    'path' => $full,
                    'label' => $nama,
                ];
            } elseif ($nama !== '') {
                $out[] = ['tipe' => $tipe, 'kind' => 'file', 'name' => $nama, 'label' => $nama];
            }
        }

        return $out;
    }

    /**
     * Isi satu tabel berdasarkan urutan label paragraf.
     * $tableNo 1 = Bagian I (pelapor), 2 = Bagian II (pemilik sistem).
     * Label dan gugus titik berada di paragraf terpisah, sehingga pengisian
     * mencari ke paragraf KLAKSON berikutnya yang masih kosong.
     */
    private function fillTable(DOMXPath $xpath, DOMDocument $dom, $table, $item, int $tableNo): void
    {
        $nodes = $xpath->query('.//w:p', $table);
        $paras = [];
        foreach ($nodes as $p) {
            $paras[] = $p;
        }
        $used = [];
        $consumed = [];

        $take = function (string $key, int $occurrence = 1) use (&$used) {
            $used[$key] = ($used[$key] ?? 0) + 1;

            return $used[$key] === $occurrence;
        };

        $count = count($paras);
        for ($i = 0; $i < $count; $i++) {
            $p = $paras[$i];
            $full = trim($p->textContent);
            if ($full === '') {
                continue;
            }
            $low = mb_strtolower($full);

            // Kategori insiden: tiap nama kategori di paragrafnya sendiri.
            if ($this->isCategoryParagraph($low)) {
                $this->markCategories($xpath, $dom, $p, $this->text($item, 'kategori_insiden'));
                continue;
            }
            if (mb_strpos($low, 'lainnya') !== false && $this->hasDots($p, $xpath)) {
                $this->fillDots($xpath, $p, $this->text($item, 'kategori_lainnya'));
                continue;
            }
            // Jenis layanan [Proaktif] [Reaktif].
            if (mb_strpos($low, 'proaktif') !== false) {
                $this->markBracketOptions($xpath, $p, [
                    'Proaktif' => $this->text($item, 'jenis_layanan') === 'Proaktif',
                    'Reaktif' => $this->text($item, 'jenis_layanan') === 'Reaktif',
                ]);
                continue;
            }
            // Downtime [ya] [tidak] + paragraf durasi terpisah.
            if (mb_strpos($low, '[ya]') !== false) {
                $down = (bool) $this->field($item, 'is_downtime');
                $this->markBracketOptions($xpath, $p, ['ya' => $down, 'tidak' => !$down]);
                continue;
            }
            if (mb_strpos($low, 'durasi waktu') !== false) {
                $this->fillSelfOrNext($xpath, $paras, $i, $consumed, $this->text($item, 'durasi_downtime'));
                continue;
            }

            if ($tableNo === 1) {
                $this->fillBagianI($xpath, $paras, $i, $consumed, $low, $item, $take);
            } else {
                $this->fillBagianII($xpath, $paras, $i, $consumed, $low, $item, $take);
            }
        }
    }

    private function takeCount(string $key): int
    {
        // Hitungan disimpan di properti agar reset tiap dokumen.
        $this->takeCounts[$key] = ($this->takeCounts[$key] ?? 0) + 1;

        return $this->takeCounts[$key];
    }

    private function field($item, string $key)
    {
        if (is_array($item)) {
            return $item[$key] ?? null;
        }

        return $item->{$key} ?? null;
    }

    private function text($item, string $key): string
    {
        $v = $this->field($item, $key);
        if ($v === null || $v === '') {
            return '';
        }

        return (string) $v;
    }

    private function fmtDate($value, string $format = 'd F Y'): string
    {
        if (empty($value)) {
            return '';
        }
        try {
            return date($format, strtotime((string) $value));
        } catch (\Throwable) {
            return (string) $value;
        }
    }

}