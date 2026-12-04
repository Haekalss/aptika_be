<?php

namespace App\Services\Smki;

use App\Models\SmkiDaftarKriptografi;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SmkiDaftarKriptografiExcelService
{
    public function generateExcel(SmkiDaftarKriptografi $record): string
    {
        $record->loadMissing('items');
        $tempDir = storage_path('app/temp');
        File::ensureDirectoryExists($tempDir);

        $safeNo = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
        $outputPath = $tempDir . '/DKR_' . $safeNo . '_' . uniqid() . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Kriptografi');

        // 1. Kop Surat (B1:I4) sesuai file asli
        $sheet->mergeCells('B1:C4');
        $logoPath = resource_path('templates/logo-jabar.png');
        if (is_file($logoPath)) {
            $drawing = new Drawing();
            $drawing->setName('Logo Jabar');
            $drawing->setPath($logoPath);
            $drawing->setCoordinates('B1');
            $drawing->setHeight(68);
            $drawing->setOffsetX(16);
            $drawing->setOffsetY(6);
            $drawing->setWorksheet($sheet);
        }

        $sheet->mergeCells('D1:I1');
        $sheet->setCellValue('D1', 'DAFTAR KRIPTOGRAFI');
        $sheet->getStyle('D1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('D1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $tglEfektif = $record->tanggal_berlaku_efektif?->format('Y-m-d') ?? '';
        $tglUpdate = $record->terakhir_update?->format('Y-m-d') ?? '';

        $sheet->setCellValue('D2', 'Tanggal Berlaku Efektif:');
        $sheet->mergeCells('D3:D4');
        $sheet->setCellValue('D3', $tglEfektif);

        $sheet->setCellValue('E2', 'Update Terakhir');
        $sheet->mergeCells('E3:E4');
        $sheet->setCellValue('E3', $tglUpdate);

        $sheet->setCellValue('F2', 'No.Dokumen:');
        $sheet->setCellValue('G2', $record->no_dokumen);
        $sheet->setCellValue('H2', 'Disusun oleh :');
        $sheet->setCellValue('I2', $record->disusun_oleh ?: 'Tim SMKI');

        $sheet->setCellValue('F3', 'Kategori Dokumen :');
        $sheet->setCellValue('G3', $record->kategori_dokumen ?: 'Internal');
        $sheet->setCellValue('H3', 'Diperiksa oleh :');
        $sheet->setCellValue('I3', $record->diperiksa_oleh ?: 'Sekretaris SMKI');

        $sheet->setCellValue('F4', 'Versi :');
        $sheet->setCellValue('G4', $record->versi ?: '1.0');

        $sheet->getStyle('B1:I4')->applyFromArray([
            'font'      => ['size' => 10],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('D1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // 2. Baris Terakhir update
        $sheet->setCellValue('G6', 'Terakhir update:');
        $sheet->setCellValue('H6', $tglUpdate);
        $sheet->getStyle('G6')->getFont()->setSize(10);

        // 3. Header Tabel Hijau (B7:H7)
        $headers = [
            'B7' => 'No',
            'C7' => 'Enkripsi',
            'D7' => 'Tempat Diterapkan',
            'E7' => 'Algoritma Enkripsi',
            'F7' => 'Key Management',
            'G7' => 'Pemegang Kunci Enkripsi',
            'H7' => 'Penerbit',
        ];
        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }

        $sheet->getStyle('B7:H7')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '34A853']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // 4. Isi Data (B8:H...)
        $row = 8;
        foreach ($record->items as $idx => $item) {
            $sheet->setCellValue("B{$row}", $idx + 1);
            $sheet->setCellValue("C{$row}", $item->enkripsi);
            $sheet->setCellValue("D{$row}", $item->tempat_diterapkan);
            $sheet->setCellValue("E{$row}", $item->algoritma_enkripsi ?: '-');
            $sheet->setCellValue("F{$row}", $item->key_management ?: '-');
            $sheet->setCellValue("G{$row}", $item->pemegang_kunci ?: '-');
            $sheet->setCellValue("H{$row}", $item->penerbit ?: '-');
            $row++;
        }

        $lastRow = max(8, $row - 1);
        $sheet->getStyle("B7:H{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
        ]);
        $sheet->getStyle("B8:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach (['B' => 6, 'C' => 16, 'D' => 36, 'E' => 20, 'F' => 18, 'G' => 24, 'H' => 18, 'I' => 18] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($outputPath);

        return $outputPath;
    }
}
