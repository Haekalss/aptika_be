<?php

namespace App\Services\Traits;

use App\Models\SmkiHakAksesFisik;
use DOMDocument;
use DOMXPath;
use ZipArchive;

trait HakAksesFisikDocxHelpersTrait
{
    use HakAksesFisikSignatoryTrait;

    protected function buildParagraphMap(DOMXPath $xp): array
    {
        $pMap = [];
        foreach ($xp->query('//w:p') as $idx => $p) {
            $pMap[$idx] = ['node' => $p, 'text' => trim($p->textContent)];
        }

        return $pMap;
    }

    protected function fillHakAksesParagraphs(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        array $pMap,
        SmkiHakAksesFisik $form
    ): void {
        $exactMap = $this->buildExactParagraphReplacements($form);
        $offsetMap = $this->buildOffsetParagraphReplacements($form);

        foreach ($pMap as $idx => $item) {
            $p = $item['node'];
            $text = $item['text'];

            if (isset($exactMap[$text])) {
                $this->setParagraphText($dom, $xp, $p, $exactMap[$text]);
                continue;
            }
            if (isset($offsetMap[$text])) {
                $this->setOffsetParagraph($dom, $xp, $pMap, $idx + 2, $offsetMap[$text]);
                continue;
            }
            $this->applySubstringOrSignerRow($zip, $dom, $xp, $pMap, $idx, $p, $text, $form);
        }
    }

    private function buildExactParagraphReplacements(SmkiHakAksesFisik $form): array
    {
        return [
            '1.1' => $form->header_no_revisi ?: '1.1',
        ];
    }

    private function buildOffsetParagraphReplacements(SmkiHakAksesFisik $form): array
    {
        return [
            'Nama' => $form->nama_pemohon ?: '-',
            'Jabatan' => $form->jabatan ?: '-',
            'Tanggal' => $this->tanggalIndo($form->tanggal_pengajuan ?: now()),
            'No. HP' => $form->no_handphone ?: '-',
            'Email' => $form->email ?: '-',
        ];
    }

    private function applySubstringOrSignerRow(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        array $pMap,
        int $idx,
        $p,
        string $text,
        SmkiHakAksesFisik $form
    ): void {
        if (str_contains($text, 'Unit Kerja/Penyedia')) {
            $this->setOffsetParagraph($dom, $xp, $pMap, $idx + 2, $form->unit_kerja ?: '-');
            return;
        }
        $line = $this->resolveParagraphLineReplacement($text, $form);
        if ($line !== null) {
            $this->setParagraphText($dom, $xp, $p, $line);
            return;
        }
        $this->applySignatoryRow($zip, $dom, $xp, $pMap, $idx, $text, $form);
    }

    private function resolveParagraphLineReplacement(string $text, SmkiHakAksesFisik $form): ?string
    {
        $ruang = (array) $form->ruangan_akses;
        $keperluan = (array) $form->keperluan_alasan;
        $tglBerlaku = $form->header_tanggal_berlaku ? $this->tanggalIndo($form->header_tanggal_berlaku) : '07 Juli 2022';

        $rules = [
            'FR-019//KOM.03.05' => $form->header_no_dokumen ?: 'FR-019//KOM.03.05/ SANDIKAMI',
            '07 Juli 2022' => $tglBerlaku,
            'Jenis Permintaan' => $this->formatJenisPermintaan($form),
            'Ruang NOC' => $this->formatCheckboxGroup(['Data Center', 'Ruang NOC', 'UPS', 'Akses Genset Gedung'], $ruang),
            'Ruang SOC' => $this->formatCheckboxGroup(['Pintu Utama', 'Ruang SOC', 'Akses Genset DC'], $ruang),
            'Monitoring' => $this->formatCheckboxGroup(['Instansi', 'Monitoring', 'Perawatan'], $keperluan),
            'Lainnya : Pindah Tugas' => $this->formatKeperluanLainnya($form, $keperluan),
            'Sementara' => $this->formatSifatAkses($form),
            '7 x 24 jam' => $this->formatWaktuAksesLine($form),
            'berlaku sampai tanggal' => $this->formatBerlakuSampai($form),
        ];

        foreach ($rules as $needle => $replacement) {
            if (str_contains($text, $needle)) {
                return $replacement;
            }
        }

        return null;
    }

    private function formatJenisPermintaan(SmkiHakAksesFisik $form): string
    {
        $jenis = strtolower($form->jenis_permintaan ?: 'pendaftaran');

        return 'Jenis Permintaan :   '
            . $this->cb($jenis === 'pendaftaran') . 'Pendaftaran   '
            . $this->cb($jenis === 'penutupan') . 'Penutupan';
    }

    private function formatKeperluanLainnya(SmkiHakAksesFisik $form, array $keperluan): string
    {
        $ket = $form->keperluan_lainnya ?: 'Pindah Tugas /Mutasi OPD lain';
        $hasLain = in_array('Lainnya', $keperluan, true) || !empty($form->keperluan_lainnya);

        return $this->cb($hasLain) . 'Lainnya : ' . $ket;
    }

    private function formatSifatAkses(SmkiHakAksesFisik $form): string
    {
        $sifat = strtolower($form->sifat_akses ?: 'permanen');

        return $this->cb($sifat === 'permanen') . 'Permanen   ' . $this->cb($sifat === 'sementara') . 'Sementara';
    }

    private function formatBerlakuSampai(SmkiHakAksesFisik $form): string
    {
        $tgl = $form->berlaku_sampai ? $this->tanggalIndo($form->berlaku_sampai) : '……………………………….';

        return $this->cb(!empty($form->berlaku_sampai)) . 'Hal Akses ini berlaku sampai tanggal : ' . $tgl;
    }

    private function formatCheckboxGroup(array $labels, array $selected): string
    {
        return implode('   ', array_map(
            fn (string $label) => $this->cb(in_array($label, $selected, true)) . $label,
            $labels
        ));
    }

    private function formatWaktuAksesLine(SmkiHakAksesFisik $form): string
    {
        $waktu = $form->waktu_akses ?: '7 x 24 jam';
        $is7x24 = (bool) preg_match('/7\s*x\s*24|24\s*jam/i', $waktu);
        $isKerja = (bool) preg_match('/08\.00|kerja/i', $waktu);
        $isLain = !$is7x24 && !$isKerja;
        $ketLain = $isLain ? ($form->waktu_akses_lainnya ?: $waktu) : '………………………..';

        return $this->cb($is7x24) . '7 x 24 jam   '
            . $this->cb($isKerja) . '08.00 – 17.00   '
            . $this->cb($isLain) . 'Lainnya : ' . $ketLain;
    }

    private function cb(bool $checked): string
    {
        return $checked ? '☑ ' : '□ ';
    }
}
