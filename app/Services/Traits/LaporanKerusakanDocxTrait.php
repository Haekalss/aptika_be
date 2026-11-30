<?php

namespace App\Services\Traits;

use App\Models\LaporanKerusakanDataCenter;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;
use ZipArchive;

trait LaporanKerusakanDocxTrait
{
    use LaporanKerusakanSignatureTrait;

    protected function formatTanggalIndo(?string $value, string $fallback = '20 Januari 2022'): string
    {
        if (!$value) {
            return $fallback;
        }
        try {
            return Carbon::parse($value)->locale('id')->translatedFormat('d F Y');
        } catch (\Exception) {
            return $value;
        }
    }

    protected function buildSingleSignersMeta(LaporanKerusakanDataCenter $laporan, array $meta): array
    {
        $pelaporDefault = $laporan->pelapor_nama ?: ($laporan->pelapor?->name ?: 'Teknisi Data Center');
        $disusun = $meta['disusun_nama'] ?? $pelaporDefault;
        $disusunNip = (string) ($meta['disusun_nip'] ?? '');
        [$mengetahui, $mengetahuiNip, $rawDate] = $this->resolveSupervisorMeta($laporan, $meta);

        return [
            'disusun_nama' => $disusun,
            'disusun_nip' => $disusunNip,
            'mengetahui_nama' => $mengetahui,
            'mengetahui_nip' => $mengetahuiNip,
            'tanggal_ttd' => Carbon::parse($rawDate)->locale('id')->translatedFormat('d F Y'),
            'doc_meta' => $this->resolveDocMeta($meta, $laporan),
        ];
    }

    private function resolveSupervisorMeta(LaporanKerusakanDataCenter $laporan, array $meta): array
    {
        $baseDate = $laporan->tanggal ?: now();
        $isClosed = $laporan->status === 'Closed' || !empty($laporan->validated_at);
        if (!$isClosed) {
            $draftName = $laporan->supervisor_nama
                ? $laporan->supervisor_nama . ' (Draft / Menunggu Validasi)'
                : '……………………………….';

            return [$draftName, '', $baseDate];
        }

        $spDefault = $laporan->supervisor_nama ?: ($laporan->supervisor?->name ?: 'Supervisor Data Center');
        $mengetahui = $meta['mengetahui_nama'] ?? $spDefault;
        $mengetahuiNip = (string) ($meta['mengetahui_nip'] ?? '');

        return [$mengetahui, $mengetahuiNip, $laporan->validated_at ?: $baseDate];
    }

    protected function resolveDocMeta(array $meta, $report = null): array
    {
        $reportDate = $report?->tanggal_berlaku ? Carbon::parse($report->tanggal_berlaku)->format('Y-m-d') : null;
        $rawBerlaku = $meta['tanggal_berlaku'] ?? $reportDate;

        return [
            'no_dokumen' => ($meta['no_dokumen'] ?? $report?->no_dokumen) ?: 'F24-SMKI',
            'no_revisi' => ($meta['no_revisi'] ?? $report?->no_revisi) ?: '1.0',
            'tanggal_berlaku' => $this->formatTanggalIndo($rawBerlaku),
        ];
    }

    protected function populateDocument(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        $laporans,
        string $disusunNama,
        string $disusunNip,
        string $mengetahuiNama,
        string $mengetahuiNip,
        string $tanggalTtd,
        array $docMeta = []
    ): void {
        Carbon::setLocale('id');

        $tables = $xpath->query('//w:tbl');
        $table0 = $tables->item(0);
        if (!$table0) {
            throw new Exception('Tabel laporan tidak ditemukan dalam template FR-024.');
        }

        $this->fillDataTable($dom, $xpath, $table0, $laporans, $docMeta);

        $table1 = $tables->item(1);
        if ($table1) {
            $this->fillSignatureTable(
                $zip,
                $dom,
                $xpath,
                $table1,
                $disusunNama,
                $disusunNip,
                $mengetahuiNama,
                $mengetahuiNip,
                $tanggalTtd
            );
        }
    }

    protected function fillDataTable(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMElement $dataTable,
        $laporans,
        array $docMeta
    ): void {
        $rows = $xpath->query('w:tr', $dataTable);
        $headerMap = [
            0 => (string) ($docMeta['no_dokumen'] ?? ''),
            1 => (string) ($docMeta['no_revisi'] ?? ''),
            2 => (string) ($docMeta['tanggal_berlaku'] ?? ''),
        ];
        foreach ($headerMap as $rowIndex => $val) {
            $row = $val !== '' ? $rows->item($rowIndex) : null;
            if ($row) {
                $this->setRowCellText($dom, $xpath, $row, 4, $val);
            }
        }

        $templateRowNode = $rows->item(5);
        if (!$templateRowNode) {
            return;
        }

        $templateRow = $templateRowNode->cloneNode(true);
        for ($i = $rows->length - 1; $i >= 5; $i--) {
            $dataTable->removeChild($rows->item($i));
        }

        $this->populateDamageReportRows($dom, $xpath, $dataTable, $templateRow, $laporans);
    }

    private function populateDamageReportRows(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMElement $dataTable,
        DOMElement $templateRow,
        $laporans
    ): void {
        if (count($laporans) === 0) {
            $emptyValues = ['1', '-', '-', 'Tidak ada data laporan kerusakan', '-', '-', '-', '-', '-', '-'];
            $this->appendDamageRow($dom, $xpath, $dataTable, $templateRow, $emptyValues);
            return;
        }

        $no = 1;
        foreach ($laporans as $item) {
            $rowValues = $this->extractDamageRowValues($item, $no++);
            $this->appendDamageRow($dom, $xpath, $dataTable, $templateRow, $rowValues);
        }
    }

    private function appendDamageRow(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMElement $dataTable,
        DOMElement $templateRow,
        array $rowValues
    ): void {
        $newRow = $templateRow->cloneNode(true);
        $cells = $xpath->query('w:tc', $newRow);
        foreach ($rowValues as $c => $val) {
            $cell = $cells->item($c);
            if ($cell) {
                $this->setCellText($dom, $xpath, $cell, $val);
            }
        }
        $dataTable->appendChild($newRow);
    }

    private function extractDamageRowValues($item, int $no): array
    {
        $statusMap = [
            'selesai' => 'Selesai',
            'closed' => 'Selesai',
            'sedang_dikerjakan' => 'Sedang Dikerjakan',
            'diproses' => 'Sedang Dikerjakan',
            'dibatalkan' => 'Dibatalkan',
        ];
        $statusKey = strtolower((string) $item->status);

        return [
            (string) $no,
            $this->formatTanggalIndo($item->tanggal, '-'),
            $item->jam ?: '-',
            $this->formatDamageAssetLabel($item),
            $item->jenis_kerusakan ?: '-',
            $item->penyebab ?: '-',
            $item->uraian_tindakan ?: '-',
            ($item->penanggung_jawab_nama ?: $item->penanggungJawab?->name) ?: '-',
            $statusMap[$statusKey] ?? 'Baru Dilaporkan',
            $this->formatTanggalIndo($item->target_selesai, '-'),
        ];
    }

    private function formatDamageAssetLabel($item): string
    {
        $label = ($item->nama_aset ?: $item->asset?->nama_aset) ?: '-';
        $code = $item->kode_aset ? " ({$item->kode_aset})" : '';
        $rack = $item->lokasi_rak ? " - Lokasi: {$item->lokasi_rak}" : '';

        return $label . $code . $rack;
    }
}
