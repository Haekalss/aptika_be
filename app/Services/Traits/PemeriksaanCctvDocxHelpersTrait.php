<?php

namespace App\Services\Traits;

use App\Models\SmkiPemeriksaanCctv;
use DOMDocument;
use DOMNode;
use DOMXPath;
use ZipArchive;

trait PemeriksaanCctvDocxHelpersTrait
{
    protected function fillPemeriksaanKopAndInfo(
        DOMDocument $dom,
        DOMXPath $xpath,
        $rows,
        SmkiPemeriksaanCctv $pemeriksaan,
        array $options
    ): void {
        $kop = [
            0 => trim((string) ($options['no_dokumen'] ?? '')),
            1 => trim((string) ($options['no_revisi'] ?? '')),
            2 => trim((string) ($options['tanggal_berlaku'] ?? '')),
        ];
        foreach ($kop as $i => $val) {
            if ($val !== '') {
                $this->setRowCellText($dom, $xpath, $rows->item($i), 4, $val);
            }
        }

        $info = [
            3 => (string) $pemeriksaan->lingkup,
            4 => (string) $pemeriksaan->perangkat_perekaman,
            5 => $this->tanggalIndo($pemeriksaan->tanggal_pemeriksaan),
            6 => (string) $pemeriksaan->kesesuaian_waktu,
        ];
        foreach ($info as $i => $val) {
            $this->setRowCellText($dom, $xpath, $rows->item($i), 2, $val, 'left');
        }
    }

    protected function fillPemeriksaanItems(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $table,
        $rows,
        SmkiPemeriksaanCctv $pemeriksaan
    ): void {
        $templateRow = $rows->item($rows->length - 1)->cloneNode(true);
        for ($i = $rows->length - 1; $i >= 8; $i--) {
            $table->removeChild($rows->item($i));
        }

        $aligns = ['left', 'left', 'left', 'left', null, null, null, 'left', 'left', 'left'];
        $no = 1;
        foreach ($pemeriksaan->items as $item) {
            $row = $templateRow->cloneNode(true);
            $this->preventRowSplit($dom, $xpath, $row);
            $cells = $xpath->query('w:tc', $row);
            $data = [
                (string) $no++,
                (string) $item->kode_cctv,
                (string) $item->nama_cctv,
                (string) $item->lokasi,
                (string) $item->fungsi,
                (string) $item->rekaman,
                (string) $item->obstacle,
                (string) $item->keterangan,
                (string) $item->tindak_lanjut,
                (string) $item->petugas,
            ];
            foreach ($data as $c => $text) {
                $cell = $cells->item($c);
                if ($cell) {
                    $this->setCellText($dom, $xpath, $cell, $text, $aligns[$c]);
                }
            }
            $table->appendChild($row);
        }
    }

    protected function applyCctvSignerSection(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        SmkiPemeriksaanCctv $pemeriksaan
    ): void {
        $nama = trim((string) $pemeriksaan->nama_pemeriksa);
        $nip = trim((string) $pemeriksaan->nip_pemeriksa);
        if ($nama . $nip === '') {
            return;
        }
        $ttePath = $this->resolveTtePath($nip, $nama);
        $this->applyCctvSignerPlaceholder($zip, $dom, $xpath, $ttePath, $nama, $nip);
    }

    private function applyCctvSignerPlaceholder(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        ?string $ttePath,
        string $nama,
        string $nip
    ): void {
        foreach ($xpath->query('//w:p') as $p) {
            $text = trim(preg_replace('/\s+/u', ' ', $p->textContent));
            if (!preg_match('/^\(\s*[….\.]+\s*\)$/u', $text)) {
                continue;
            }
            if (!$this->tryInsertCctvTteImage($zip, $dom, $xpath, $p, $ttePath)) {
                $display = $nama ?: '…';
                $this->setParagraphText($dom, $xpath, $p, " ({$display})");
                $this->appendCctvNipParagraph($dom, $xpath, $p, $nip);
            }
            return;
        }
    }

    private function tryInsertCctvTteImage(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        $p,
        ?string $ttePath
    ): bool {
        $imgPara = $ttePath ? $this->tteImageParagraph($dom, 'center') : null;
        if (!$imgPara || !$this->insertTteImage($zip, $dom, $xpath, $imgPara, $ttePath, 300)) {
            return false;
        }
        $p->parentNode->insertBefore($imgPara, $p);
        $p->parentNode->removeChild($p);

        return true;
    }

    private function appendCctvNipParagraph(DOMDocument $dom, DOMXPath $xpath, $p, string $nip): void
    {
        if ($nip !== '') {
            $nipPara = $p->cloneNode(true);
            $this->setParagraphText($dom, $xpath, $nipPara, 'NIP. ' . $nip, 'center');
            $p->parentNode->insertBefore($nipPara, $p->nextSibling);
        }
    }
}
