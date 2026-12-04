<?php

namespace App\Services;

use App\Models\SmkiFr002Header;
use App\Models\SmkiFr002KategoriAset;
use App\Models\SmkiFr002Risiko;
use App\Services\Traits\Fr002ExcelStylingTrait;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SmkiFr002ExportService
{
    use Fr002ExcelStylingTrait;

    public function exportExcel()
    {
        $header = SmkiFr002Header::latest('id')->first();
        $risikos = SmkiFr002Risiko::with(['kategoriAset', 'treatmentPlan'])
            ->where('is_deleted', false)
            ->orderBy('kode_kategori')
            ->orderBy('id')
            ->get();

        $templatePath = resource_path('templates/FR-002 Risk Register (FORMAT RISK REGISTER 2023).xlsx');
        if (!is_file($templatePath)) {
            $templatePath = base_path('../FR-002 Risk Register (FORMAT RISK REGISTER 2023).xlsx');
            if (!is_file($templatePath)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Template resmi FR-002 tidak ditemukan di resources/templates.',
                ], 404);
            }
        }

        $spreadsheet = IOFactory::createReader('Xlsx')->load($templatePath);
        $sheet = $spreadsheet->getSheetByName('Final Risk Register 2023') ?? $spreadsheet->getActiveSheet();

        $tahun = $header ? $header->tahun_periode : date('Y');
        $sheet->setCellValue('C1', "DAFTAR RISIKO (RISK REGISTER) \nDINAS KOMUNIKASI DAN INFORMATIKA PROVINSI JAWA BARAT \nTAHUN " . $tahun);
        $sheet->getStyle('C1')->getFont()->setName('Arial')->setSize(18)->setBold(true);
        $sheet->getStyle('C1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        $sheet->setCellValue('Z1', ': ' . ($header->ruang_lingkup ?? 'Fisik Data Center'));
        $sheet->setCellValue('Z2', ': ' . ($header->no_revisi ?? '4.0'));
        $tanggalDok = ($header && $header->tanggal_dokumen)
            ? ($header->tanggal_dokumen instanceof \DateTimeInterface ? $header->tanggal_dokumen->format('d/m/Y') : date('d/m/Y', strtotime((string) $header->tanggal_dokumen)))
            : date('d/m/Y');
        $sheet->setCellValue('Z3', ': ' . $tanggalDok);
        $sheet->setCellValue('Z4', ': ' . ($header->klasifikasi ?? 'Internal'));

        $this->unmergeAndClearDataRows($sheet);
        $this->populateRiskMatrixSheet($spreadsheet);

        $kategoris = SmkiFr002KategoriAset::orderBy('urutan')->get();
        if ($kategoris->isEmpty()) {
            $kategoris = collect([
                (object) ['kode_kategori' => 'A', 'nama_kategori_aset' => 'INFORMASI  ( Cetak/Elektronik )'],
                (object) ['kode_kategori' => 'B', 'nama_kategori_aset' => 'SOFTWARE (Aplikasi, S/W sistem, development tools)'],
                (object) ['kode_kategori' => 'C', 'nama_kategori_aset' => 'INFRASTRUKTUR HARDWARE DAN NETWORK'],
                (object) ['kode_kategori' => 'D', 'nama_kategori_aset' => 'FASILITAS DAN SARANA PENDUKUNG (UTILITIES)'],
                (object) ['kode_kategori' => 'E', 'nama_kategori_aset' => 'SUMBER DAYA MANUSIA DAN PIHAK KETIGA (PERSONNEL)'],
            ]);
        }

        $grouped = $risikos->groupBy('kode_kategori');
        $currentRow = 10;
        $itemNo = 1;

        foreach ($kategoris as $kat) {
            $itemsInCat = $grouped->get($kat->kode_kategori, collect());
            $this->renderCategoryHeaderRow($sheet, $currentRow++, $kat);

            foreach ($itemsInCat as $item) {
                $this->renderRiskItemRow($sheet, $currentRow++, $itemNo++, $item);
            }
        }

        $this->renderFooterAndSignature($sheet, $currentRow + 1, $header, $tanggalDok);

        $fileName = 'FR-002_Risk_Register_' . date('Ymd_His') . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function renderCategoryHeaderRow($sheet, int $currentRow, $kat): void
    {
        $sheet->getRowDimension($currentRow)->setRowHeight(22);
        $sheet->setCellValue('A' . $currentRow, $kat->kode_kategori);
        $sheet->setCellValue('B' . $currentRow, $kat->nama_kategori_aset);

        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getFont()->setName('Arial')->setSize(10)->setBold(true);
        $sheet->getStyle('A' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('B' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDE7F6');
        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    private function renderFooterAndSignature($sheet, int $currentRow, ?SmkiFr002Header $header, string $tanggalDok): void
    {
        $sheet->setCellValue('B' . $currentRow, 'Keterangan :');
        $sheet->getStyle('B' . $currentRow)->getFont()->setName('Arial')->setSize(10)->setBold(true);

        $sheet->setCellValue('C' . $currentRow, 'C= Confidentiality (Kerahasiaan)');
        $sheet->mergeCells("C{$currentRow}:D{$currentRow}");
        $sheet->getStyle('C' . $currentRow)->getFont()->setName('Arial')->setSize(10);
        $currentRow++;

        $sheet->setCellValue('C' . $currentRow, 'I=Integrity (Keutuhan)');
        $sheet->getStyle('C' . $currentRow)->getFont()->setName('Arial')->setSize(10);
        $currentRow++;

        $sheet->setCellValue('C' . $currentRow, 'A=Availability (Ketersediaan)');
        $sheet->getStyle('C' . $currentRow)->getFont()->setName('Arial')->setSize(10);
        $currentRow += 2;

        $signHeaderRow = $currentRow;
        $sheet->getRowDimension($signHeaderRow)->setRowHeight(24);
        $sheet->setCellValue('B' . $signHeaderRow, 'Ket');
        $sheet->setCellValue('C' . $signHeaderRow, 'Jabatan');
        $sheet->setCellValue('D' . $signHeaderRow, 'Nama');
        $sheet->mergeCells("D{$signHeaderRow}:E{$signHeaderRow}");
        $sheet->setCellValue('F' . $signHeaderRow, 'Tandatangan');
        $sheet->mergeCells("F{$signHeaderRow}:G{$signHeaderRow}");
        $sheet->setCellValue('H' . $signHeaderRow, 'Tanggal');

        $sheet->getStyle("B{$signHeaderRow}:H{$signHeaderRow}")->getFont()->setName('Arial')->setSize(10)->setBold(true);
        $sheet->getStyle("B{$signHeaderRow}:H{$signHeaderRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("B{$signHeaderRow}:H{$signHeaderRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("B{$signHeaderRow}:H{$signHeaderRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');

        $signDataRow = $signHeaderRow + 1;
        $sheet->getRowDimension($signDataRow)->setRowHeight(88.5);
        $sheet->setCellValue('B' . $signDataRow, 'Disiapkan oleh');
        $sheet->setCellValueExplicit('C' . $signDataRow, $header->jabatan_pengesah ?? '', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D' . $signDataRow, $header->nama_pengesah ?? '', DataType::TYPE_STRING);
        $sheet->mergeCells("D{$signDataRow}:E{$signDataRow}");
        $sheet->mergeCells("F{$signDataRow}:G{$signDataRow}");
        $sheet->setCellValue('H' . $signDataRow, $tanggalDok);

        $sheet->getStyle("B{$signDataRow}:H{$signDataRow}")->getFont()->setName('Arial')->setSize(10)->setBold(true);
        foreach (['B', 'C', 'D', 'H'] as $col) {
            $sheet->getStyle($col . $signDataRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        }
        $sheet->getStyle("B{$signDataRow}:H{$signDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $this->embedFooterSpecimen($sheet, $header, $signDataRow);

        $finalHighest = $sheet->getHighestRow();
        if ($finalHighest > $signDataRow + 1) {
            $sheet->removeRow($signDataRow + 2, $finalHighest - ($signDataRow + 1));
        }
    }

    public function exportPdf()
    {
        $header = SmkiFr002Header::latest('id')->first();
        $risikos = SmkiFr002Risiko::with(['kategoriAset', 'treatmentPlan'])
            ->where('is_deleted', false)
            ->orderBy('kode_kategori')
            ->orderBy('id')
            ->get();

        $grouped = $risikos->groupBy('kode_kategori');
        $kategoris = SmkiFr002KategoriAset::orderBy('urutan')->get();
        $groups = [];
        foreach ($kategoris as $kat) {
            $items = $grouped->get($kat->kode_kategori, collect());
            if ($items->isNotEmpty()) {
                $groups[] = ['kategori' => $kat, 'items' => $items];
            }
        }

        $specimen = $this->resolveBase64Specimen($header);
        $tahun = $header ? $header->tahun_periode : date('Y');
        $tanggalDok = $header && $header->tanggal_dokumen
            ? $header->tanggal_dokumen->format('d/m/Y')
            : date('d/m/Y');

        $pdf = Pdf::loadView('smki.fr002-pdf', [
            'header' => $header,
            'groups' => $groups,
            'tahun' => $tahun,
            'tanggalDok' => $tanggalDok,
            'specimen' => $specimen,
        ])->setPaper('a3', 'landscape');

        return $pdf->download('FR-002_Risk_Register_' . $tahun . '_' . date('Ymd_His') . '.pdf');
    }

    private function resolveBase64Specimen(?SmkiFr002Header $header): ?string
    {
        try {
            $ttePath = $this->specimenPath($header);
            return ($ttePath && is_file($ttePath)) ? base64_encode((string) file_get_contents($ttePath)) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
