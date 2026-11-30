<?php

namespace App\Services\Traits;

use App\Models\SmkiHakAksesFisik;
use App\Services\TteResolverService;
use App\Services\TteSpecimenService;
use DOMDocument;
use DOMXPath;
use ZipArchive;

trait HakAksesFisikSignatoryTrait
{
    protected function applySignatoryRow(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        array $pMap,
        int $idx,
        string $text,
        SmkiHakAksesFisik $form
    ): void {
        if ($text === 'Pemohon,') {
            $nama = ($form->pemohon_nama ?: $form->nama_pemohon) ?: '……………………………';
            $this->setOffsetParagraph($dom, $xp, $pMap, $idx + 7, "( {$nama} )", 'center');
            return;
        }
        $signers = [
            'Atasan Pemohon,' => [$form->atasan_nip, $form->atasan_nama, 'Atasan Langsung Pemohon'],
            'Penanggung Jawab Perangkat,' => [$form->penanggung_jawab_nip, $form->penanggung_jawab_nama, 'Penanggung Jawab Perangkat'],
            'Agen,' => [$form->agen_nip, $form->agen_nama, 'Agen Pelaksana'],
        ];
        if (isset($signers[$text])) {
            [$nip, $nama, $role] = $signers[$text];
            $this->applySignatoryWithTte($zip, $dom, $xp, $pMap, $idx, $nip, $nama, $role);
        }
    }

    protected function setOffsetParagraph(
        DOMDocument $dom,
        DOMXPath $xp,
        array $pMap,
        int $targetIdx,
        string $value,
        ?string $align = null
    ): void {
        if (isset($pMap[$targetIdx])) {
            $this->setParagraphText($dom, $xp, $pMap[$targetIdx]['node'], $value, $align);
        }
    }

    private function applySignatoryWithTte(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        array $pMap,
        int $idx,
        ?string $nip,
        ?string $nama,
        string $role
    ): void {
        if (!isset($pMap[$idx + 7])) {
            return;
        }
        $pNode = $pMap[$idx + 3]['node'] ?? null;
        $inserted = $pNode && $this->tryInsertTte($zip, $dom, $xp, $pNode, $nip, $nama, $role);
        if (!$inserted) {
            $display = $nama ?: '……………………………';
            $this->setParagraphText($dom, $xp, $pMap[$idx + 7]['node'], "( {$display} )", 'center');
        }
    }

    private function tryInsertTte(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        $paragraphNode,
        ?string $nip,
        ?string $nama,
        string $fallbackJabatan
    ): bool {
        $cleanNip = trim((string) $nip);
        $cleanNama = trim((string) $nama);
        if ($cleanNip . $cleanNama === '') {
            return false;
        }

        try {
            $imgPath = $this->generateDynamicTtePath($cleanNip, $cleanNama, $fallbackJabatan);
            if ($imgPath && file_exists($imgPath)) {
                $this->setAlign($dom, $xp, $paragraphNode, 'center');
                return $this->insertImageIntoParagraph($zip, $dom, $xp, $paragraphNode, $imgPath, 200);
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    private function generateDynamicTtePath(string $nip, string $nama, string $fallbackJabatan): ?string
    {
        $pegawai = app(TteResolverService::class)->find($nip, $nama);
        $strippedNama = trim(preg_replace('/\s*\([^)]*\)\s*/', ' ', $nama));
        $payload = $pegawai ?: [
            'nama' => $strippedNama ?: $nama,
            'nip' => $nip ?: '-',
            'jabatan' => $fallbackJabatan,
            'pangkat' => '',
        ];

        return app(TteSpecimenService::class)->generate($payload, null);
    }
}
