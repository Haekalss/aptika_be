<?php

namespace App\Services\Smki\AsetInformasi\Export;

use App\Models\SmkiFormulirAsetInformasi;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AsetInformasiExcelExport
{
    public function download(SmkiFormulirAsetInformasi $formulir): StreamedResponse
    {
        $spreadsheet = $this->build($formulir);

        $cleanNomor = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $formulir->no_formulir ?? 'FR-028');
        $filename = "FR-028_{$cleanNomor}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function build(SmkiFormulirAsetInformasi $formulir): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();

        $this->fillUnitKerjaSheet($spreadsheet->getActiveSheet(), $formulir);
        $this->fillIntangibleSheet($spreadsheet->createSheet(), $formulir);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    // -----------------------------------------------------------------
    // SHEET 1: Unit Kerja (Aset Informasi)
    // -----------------------------------------------------------------
    private function fillUnitKerjaSheet(Worksheet $sheet, SmkiFormulirAsetInformasi $formulir): void
    {
        $sheet->setTitle('Unit Kerja');
        $sheet->setShowGridlines(true);

        $sheet->mergeCells('A1:L1');
        $sheet->mergeCells('A2:L2');
        $sheet->setCellValue('A1', 'DAFTAR ASET INFORMASI');
        $sheet->setCellValue('A2', 'BIDANG '.strtoupper($formulir->bidang_nama ?? 'APTIKA'));

        $sheet->getStyle('A1:L2')->getFont()->setName('Calibri')->setBold(true)->setSize(11);
        $sheet->getStyle('A1:L2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A1:L2')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getRowDimension(1)->setRowHeight(22);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(10);
        $sheet->getRowDimension(4)->setRowHeight(10);

        $headers = [
            'A5' => 'No',
            'B5' => 'Kode',
            'C5' => "Nama Aset\nInformasi",
            'D5' => 'Klasifikasi',
            'E5' => "Tahun\nPembuatan",
            'F5' => "Tahun Update\nTerakhir",
            'G5' => 'Deskripsi',
            'H5' => "Format\nPenyimpanan",
            'I5' => "Masa\nSimpan",
            'J5' => "Lokasi\nPenyimpanan",
            'K5' => "Pemilik Asset\nInformasi",
            'L5' => 'Keterangan',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        $this->styleHeaderRow($sheet, 'A5:L5', 5, 36);

        $lastDataRow = $this->writeUnitKerjaRows($sheet, $formulir);

        $sheet->getStyle("A5:L{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $dataRange = "A6:L{$lastDataRow}";
        $sheet->getStyle($dataRange)->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle($dataRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle("A6:B{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D6:F{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("H6:I{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("L6:L{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getStyle("C6:C{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        $sheet->getStyle("G6:G{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        $sheet->getStyle("J6:K{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);

        $widths = [
            'A' => 6, 'B' => 14, 'C' => 28, 'D' => 14, 'E' => 13, 'F' => 14,
            'G' => 35, 'H' => 15, 'I' => 13, 'J' => 24, 'K' => 24, 'L' => 14,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    /**
     * @return int nomor baris terakhir yang berisi data
     */
    private function writeUnitKerjaRows(Worksheet $sheet, SmkiFormulirAsetInformasi $formulir): int
    {
        $row = 6;
        $items = $formulir->unitKerjaDetails;

        if ($items->isEmpty()) {
            $this->writeEmptyUnitKerjaRow($sheet, $row);

            return $row;
        }

        foreach ($items as $index => $item) {
            $sheet->setCellValue("A{$row}", $index + 1);
            $sheet->setCellValueExplicit("B{$row}", $item->kode_aset ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$row}", $item->nama_aset, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$row}", $item->klasifikasi, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$row}", $item->tahun_pembuatan ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$row}", $item->tahun_update ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$row}", $item->deskripsi ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$row}", $item->format_penyimpanan, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("I{$row}", $item->masa_simpan ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("J{$row}", $item->lokasi_penyimpanan ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("K{$row}", $item->pemilik_aset ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("L{$row}", $item->keterangan ?? '-', DataType::TYPE_STRING);

            $sheet->getRowDimension($row)->setRowHeight(
                $this->rowHeight(
                    [strlen($item->deskripsi ?? ''), strlen($item->nama_aset ?? '')],
                    [100, 50],
                    [50, 30],
                    48,
                    34
                )
            );

            $row++;
        }

        return $row - 1;
    }

    private function writeEmptyUnitKerjaRow(Worksheet $sheet, int $row): void
    {
        $sheet->setCellValue("A{$row}", '1');
        $sheet->setCellValue("B{$row}", '-');
        $sheet->setCellValue("C{$row}", 'NIHIL');
        $sheet->setCellValue("D{$row}", '-');
        $sheet->setCellValue("E{$row}", '-');
        $sheet->setCellValue("F{$row}", '-');
        $sheet->setCellValue("G{$row}", '-');
        $sheet->setCellValue("H{$row}", '-');
        $sheet->setCellValue("I{$row}", '-');
        $sheet->setCellValue("J{$row}", '-');
        $sheet->setCellValue("K{$row}", '-');
        $sheet->setCellValue("L{$row}", '-');
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    // -----------------------------------------------------------------
    // SHEET 2: Intangible
    // -----------------------------------------------------------------
    private function fillIntangibleSheet(Worksheet $sheet, SmkiFormulirAsetInformasi $formulir): void
    {
        $sheet->setTitle('Intangible');
        $sheet->setShowGridlines(true);
        $sheet->getRowDimension(1)->setRowHeight(12);

        $this->writeFormInfoBox($sheet, $formulir);

        $sheet->mergeCells('B6:C6');
        $sheet->setCellValue('B6', 'Dokumen Terbatas');
        $sheet->getStyle('B6')->getFont()->setName('Calibri')->setItalic(true)->setSize(10);
        $sheet->getStyle('B6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('C4:J5');
        $sheet->setCellValue('C4', 'DAFTAR ASET');
        $titleStyle = $sheet->getStyle('C4:J5');
        $titleStyle->getFont()->setName('Calibri')->setBold(true)->setSize(16);
        $titleStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $titleStyle->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $headers = [
            'A7' => 'No',
            'B7' => 'Layanan',
            'C7' => 'Nama Aset',
            'D7' => 'Sub Klasifikasi',
            'E7' => 'Pemilik Aset',
            'F7' => 'Kerahasiaan',
            'G7' => 'Integritas',
            'H7' => 'Ketersediaan',
            'I7' => 'Nilai',
            'J7' => 'Keterangan',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        $this->styleHeaderRow($sheet, 'A7:J7', 7, 30);

        $lastDataRow = $this->writeIntangibleRows($sheet, $formulir);

        $sheet->getStyle("A7:J{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $dataRange = "A8:J{$lastDataRow}";
        $sheet->getStyle($dataRange)->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle($dataRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle("A8:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("F8:J{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B8:E{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);

        $widths = [
            'A' => 12, 'B' => 26, 'C' => 30, 'D' => 22, 'E' => 20,
            'F' => 14, 'G' => 13, 'H' => 14, 'I' => 10, 'J' => 14,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    private function writeFormInfoBox(Worksheet $sheet, SmkiFormulirAsetInformasi $formulir): void
    {
        $sheet->setCellValue('A2', 'No Formulir');
        $sheet->setCellValueExplicit('B2', $formulir->no_formulir ?? 'FR-028-SMKI', DataType::TYPE_STRING);
        $sheet->setCellValue('A3', 'Rev');
        $sheet->setCellValueExplicit('B3', $formulir->revisi ?? '0', DataType::TYPE_STRING);
        $sheet->setCellValue('A4', 'Tanggal');
        $sheet->setCellValue('B4', $formulir->tanggal ? $formulir->tanggal->format('d-M-y') : date('d-M-y'));
        $sheet->setCellValue('A5', 'Klasifikasi');
        $sheet->setCellValue('B5', 'Intangible');

        $sheet->getStyle('A2:B5')->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle('A2:A5')->getFont()->setBold(false);
        $sheet->getStyle('B5')->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle('A2:B5')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A2:A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle('B2:B4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle('B5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    }

    /**
     * @return int nomor baris terakhir yang berisi data
     */
    private function writeIntangibleRows(Worksheet $sheet, SmkiFormulirAsetInformasi $formulir): int
    {
        $row = 8;
        $items = $formulir->intangibleDetails;

        if ($items->isEmpty()) {
            $this->writeEmptyIntangibleRow($sheet, $row);

            return $row;
        }

        foreach ($items as $index => $item) {
            $sheet->setCellValueExplicit("A{$row}", $item->kode_aset ?? ('INT-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$row}", $item->layanan ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$row}", $item->nama_aset, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$row}", $item->sub_klasifikasi ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$row}", $item->pemilik_aset ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValue("F{$row}", $item->kerahasiaan);
            $sheet->setCellValue("G{$row}", $item->integritas);
            $sheet->setCellValue("H{$row}", $item->ketersediaan);
            $sheet->setCellValue("I{$row}", $item->nilai);
            $sheet->setCellValueExplicit("J{$row}", $item->keterangan, DataType::TYPE_STRING);

            $sheet->getRowDimension($row)->setRowHeight(
                $this->rowHeight(
                    [
                        strlen($item->nama_aset ?? ''),
                        strlen($item->sub_klasifikasi ?? ''),
                        strlen($item->layanan ?? ''),
                    ],
                    [60, 40, 40],
                    [30, 20, 25],
                    45,
                    32
                )
            );

            $row++;
        }

        return $row - 1;
    }

    private function writeEmptyIntangibleRow(Worksheet $sheet, int $row): void
    {
        $sheet->setCellValue("A{$row}", 'INT-001');
        $sheet->setCellValue("B{$row}", '-');
        $sheet->setCellValue("C{$row}", 'NIHIL');
        $sheet->setCellValue("D{$row}", '-');
        $sheet->setCellValue("E{$row}", '-');
        $sheet->setCellValue("F{$row}", '-');
        $sheet->setCellValue("G{$row}", '-');
        $sheet->setCellValue("H{$row}", '-');
        $sheet->setCellValue("I{$row}", '-');
        $sheet->setCellValue("J{$row}", '-');
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    private function styleHeaderRow(Worksheet $sheet, string $range, int $row, int $height): void
    {
        $sheet->getRowDimension($row)->setRowHeight($height);

        $style = $sheet->getStyle($range);
        $style->getFont()->setName('Calibri')->setBold(true)->setSize(10);
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $style->getAlignment()->setWrapText(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD6DCE4');
    }

    /**
     * Hitung tinggi baris dinamis berdasarkan panjang teks.
     *
     * @param  array<int, int>  $lengths
     * @param  array<int, int>  $largeThresholds
     * @param  array<int, int>  $mediumThresholds
     */
    private function rowHeight(array $lengths, array $largeThresholds, array $mediumThresholds, int $largeHeight, int $mediumHeight): int
    {
        foreach ($lengths as $i => $length) {
            if ($length > $largeThresholds[$i]) {
                return $largeHeight;
            }
        }

        foreach ($lengths as $i => $length) {
            if ($length > $mediumThresholds[$i]) {
                return $mediumHeight;
            }
        }

        return 24;
    }
}
