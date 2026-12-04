<?php

namespace App\Services\Traits;

use App\Models\SmkiKerentananWeb;

/**
 * Builder tabel Metadata, Checklist Kerentanan (5-grid dengan merge presisi), & Pengesahan TTE.
 */
trait KerentananWebDocxTablesTrait
{
    protected function buildMetadataTableXml(SmkiKerentananWeb $record): string
    {
        $rows = [
            ['Nama Instansi', $record->nama_instansi ?: 'Dinas Komunikasi dan Informatika Provinsi Jawa Barat'],
            ['Nama Aplikasi', $record->nama_aplikasi ?: '-'],
            ['PIC', $record->pic ?: '-'],
            ['Jabatan', $record->jabatan ?: '-'],
            ['Tanggal Penilaian', $this->formatTanggalIndoDocx($record->tanggal_penilaian)],
        ];

        $rowsXml = '';
        foreach ($rows as [$label, $value]) {
            $rowsXml .= '<w:tr>'
                . $this->simpleCell($label, 2300, true)
                . $this->simpleCell(':', 300, true, 'center')
                . $this->simpleCell($value, 7038, false)
                . '</w:tr>';
        }

        return '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="2300"/><w:gridCol w:w="300"/><w:gridCol w:w="7038"/></w:tblGrid>'
            . $rowsXml
            . '</w:tbl>';
    }

    protected function buildChecklistTableXml(SmkiKerentananWeb $record): string
    {
        $items = $record->items->sortBy('urutan')->values();
        $headerRow = $this->buildChecklistHeaderRow();
        $bodyRows = '';

        foreach ($items as $idx => $item) {
            $prev = $idx > 0 ? $items[$idx - 1] : null;
            $isNewCat = $prev === null || (int) $prev->no_kategori !== (int) $item->no_kategori;
            $hasSub = !empty($item->sub_kategori);
            $isNewSub = $hasSub && ($prev === null || $prev->sub_kategori !== $item->sub_kategori || $isNewCat);

            $bodyRows .= $this->buildChecklistItemRow($item, $isNewCat, $hasSub, $isNewSub);
        }

        return '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="520"/><w:gridCol w:w="1550"/><w:gridCol w:w="1450"/><w:gridCol w:w="2180"/><w:gridCol w:w="3938"/></w:tblGrid>'
            . $headerRow . $bodyRows
            . '</w:tbl>';
    }

    private function buildChecklistHeaderRow(): string
    {
        $bg = 'E8EEF5';

        return '<w:tr><w:trPr><w:tblHeader/></w:trPr>'
            . $this->styledCell($this->paragraphXml($this->runXml('No.', true, 18), 'center'), 520, $bg)
            . $this->styledCell($this->paragraphXml($this->runXml('Jenis Kerentanan', true, 18), 'left'), 3000, $bg, 2)
            . $this->styledCell($this->paragraphXml($this->runXml('Checkbox', true, 18), 'center'), 2180, $bg)
            . $this->styledCell($this->paragraphXml($this->runXml('Aktivitas', true, 18), 'left'), 3938, $bg)
            . '</w:tr>';
    }

    private function buildChecklistItemRow($item, bool $isNewCat, bool $hasSub, bool $isNewSub): string
    {
        $noText = $isNewCat ? ($item->no_kategori . '.') : '';
        $catText = $isNewCat ? (string) $item->jenis_kerentanan : '';
        $vMergeNo = $isNewCat ? 'restart' : 'continue';
        $noCell = $this->styledCell($this->paragraphXml($this->runXml($noText, true, 17), 'center'), 520, null, 1, $vMergeNo);

        if ($hasSub) {
            $subText = $isNewSub ? (string) $item->sub_kategori : '';
            $vMergeSub = $isNewSub ? 'restart' : 'continue';
            $catCells = $this->styledCell($this->paragraphXml($this->runXml($catText, true, 17), 'left'), 1550, null, 1, $vMergeNo)
                . $this->styledCell($this->paragraphXml($this->runXml($subText, true, 16), 'left'), 1450, null, 1, $vMergeSub);
        } else {
            $catCells = $this->styledCell($this->paragraphXml($this->runXml($catText, true, 17), 'left'), 3000, null, 2, $vMergeNo);
        }

        $status = (string) $item->status_checkbox;
        $chkText = ($status === 'Done' ? '☒' : '☐') . ' Done  '
            . ($status === 'Not Done' ? '☒' : '☐') . ' Not Done  '
            . ($status === 'N/A' ? '☒' : '☐') . ' N/A';
        $chkCell = $this->styledCell($this->paragraphXml($this->runXml($chkText, false, 16), 'left'), 2180);

        $aktContent = $this->paragraphXml($this->runXml((string) $item->aktivitas, false, 17), 'left');
        if (!empty($item->keterangan)) {
            $aktContent .= $this->paragraphXml($this->runXml('Catatan: ' . $item->keterangan, false, 15, '475569'), 'left', 10, 20);
        }
        $aktCell = $this->styledCell($aktContent, 3938);

        return "<w:tr>{$noCell}{$catCells}{$chkCell}{$aktCell}</w:tr>";
    }

    protected function buildSignatureTableXml(SmkiKerentananWeb $record, ?array $tteMeta): string
    {
        $kotaTanggal = ($record->kota ?: 'Bandung') . ', '
            . $this->formatTanggalIndoDocx($record->tanggal_pengesahan ?: $record->tanggal_penilaian);
        $penilai = $record->nama_penilai ?: 'Tim Keamanan Informasi';
        $nip = trim((string) $record->nip_penilai);
        $summary = sprintf(
            'Ringkasan Hasil: %d Done | %d Not Done | %d N/A (Kepatuhan: %s%%)',
            $record->items_done,
            $record->items_not_done,
            $record->items_na,
            number_format((float) $record->compliance_rate, 1)
        );

        $ttePara = $tteMeta
            ? $this->paragraphXml($this->inlineImageXml($tteMeta['relId'], 20, 220, max(50, (int) round(220 * $tteMeta['height'] / $tteMeta['width']))), 'left', 30, 30)
            : $this->paragraphXml($this->runXml("\n\n", false, 18), 'left');

        $rightBody = $this->paragraphXml($this->runXml($kotaTanggal, false, 18), 'left', 40, 10)
            . $this->paragraphXml($this->runXml('Penilai / Auditor Keamanan Informasi,', false, 18), 'left', 0, 10)
            . $ttePara
            . $this->paragraphXml($this->runXml('( ' . $penilai . ' )', true, 19), 'left', 10, 10)
            . ($nip !== '' ? $this->paragraphXml($this->runXml('NIP. ' . $nip, false, 17), 'left', 0, 10) : '');

        $noBorders = '<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>';

        return '<w:tbl>'
            . "<w:tblPr><w:tblW w:w=\"9638\" w:type=\"dxa\"/><w:tblLayout w:type=\"fixed\"/>{$noBorders}</w:tblPr>"
            . '<w:tblGrid><w:gridCol w:w="5200"/><w:gridCol w:w="4438"/></w:tblGrid>'
            . '<w:tr>'
            . '<w:tc><w:tcPr><w:tcW w:w="5200" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>'
            . $this->paragraphXml($this->runXml($summary, false, 17, '334155'), 'left', 40, 20)
            . $this->paragraphXml($this->runXml('Dokumen ini dihasilkan oleh Sistem SMKI Diskominfo Provinsi Jawa Barat.', false, 15, '64748B'), 'left', 0, 20)
            . '</w:tc>'
            . "<w:tc><w:tcPr><w:tcW w:w=\"4438\" w:type=\"dxa\"/><w:vAlign w:val=\"top\"/></w:tcPr>{$rightBody}</w:tc>"
            . '</w:tr></w:tbl>';
    }

    private function simpleCell(string $text, int $width, bool $bold, string $align = 'left'): string
    {
        return $this->styledCell($this->paragraphXml($this->runXml($text, $bold, 18), $align), $width);
    }

    private function styledCell(
        string $contentXml,
        int $width,
        ?string $fillHex = null,
        int $gridSpan = 1,
        ?string $vMerge = null
    ): string {
        $shd = $fillHex ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$fillHex}\"/>" : '';
        $span = $gridSpan > 1 ? "<w:gridSpan w:val=\"{$gridSpan}\"/>" : '';
        $vm = $vMerge === 'restart'
            ? '<w:vMerge w:val="restart"/>'
            : ($vMerge === 'continue' ? '<w:vMerge/>' : '');
        $margins = '<w:tcMar><w:top w:w="70" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tcMar>';

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$span}{$vm}{$this->cellBordersXml()}{$shd}{$margins}<w:vAlign w:val=\"top\"/></w:tcPr>{$contentXml}</w:tc>";
    }
}
