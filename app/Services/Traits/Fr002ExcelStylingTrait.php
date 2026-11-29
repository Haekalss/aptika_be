<?php

namespace App\Services\Traits;

use App\Models\Pegawai;
use App\Models\SmkiFr002Header;
use App\Models\SmkiFr002Risiko;
use App\Services\TteSpecimenService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

trait Fr002ExcelStylingTrait
{
    private function unmergeAndClearDataRows($sheet): void
    {
        foreach ($sheet->getMergeCells() as $m) {
            if (preg_match('/[A-Z]+(\d+):[A-Z]+(\d+)/', $m, $matches) && (int) $matches[1] >= 10) {
                $sheet->unmergeCells($m);
            }
        }

        $initialHighest = max($sheet->getHighestRow(), 60);
        for ($r = 10; $r <= $initialHighest; $r++) {
            $this->clearSingleSheetRow($sheet, $r);
            $sheet->getRowDimension($r)->setRowHeight(-1);
        }
    }

    private function clearSingleSheetRow($sheet, int $r): void
    {
        for ($c = 1; $c <= 32; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue($col . $r, null);
            $sheet->getStyle($col . $r)->getFill()->setFillType(Fill::FILL_NONE);
        }
    }

    private function getRiskColors(int $score): array
    {
        if ($score >= 25) {
            return ['8B0504', 'FFFFFF'];
        }
        if ($score >= 16) {
            return ['C00000', 'FFFFFF'];
        }
        if ($score >= 12) {
            return ['FF6600', 'FFFFFF'];
        }
        if ($score >= 5) {
            return ['FFFF00', '000000'];
        }
        return ['92D050', '000000'];
    }

    private function applyRiskStyling($sheet, string $scoreCell, string $catCell, int $score): void
    {
        [$fill, $fontColor] = $this->getRiskColors($score);
        foreach ([$scoreCell, $catCell] as $cell) {
            $this->styleColoredBadgeCell($sheet, $cell, $fill, $fontColor);
        }
    }

    private function applyStatusStyling($sheet, string $cell, int $score): void
    {
        [$fill, $fontColor] = $this->getRiskColors($score);
        $this->styleColoredBadgeCell($sheet, $cell, $fill, $fontColor);
    }

    private function applyMonitoringStyling($sheet, string $cell, string $status): void
    {
        if ($status === 'Closed') {
            [$fill, $fontColor] = ['E2EFDA', '375623'];
        } elseif ($status === 'On Progress') {
            [$fill, $fontColor] = ['FFF2CC', 'B25900'];
        } else {
            [$fill, $fontColor] = ['FCE4D6', 'C65911'];
        }
        $this->styleColoredBadgeCell($sheet, $cell, $fill, $fontColor);
    }

    private function styleColoredBadgeCell($sheet, string $cell, string $fill, string $fontColor): void
    {
        $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
        $sheet->getStyle($cell)->getFont()->getColor()->setRGB($fontColor);
        $sheet->getStyle($cell)->getFont()->setBold(true);
        $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    }

    private function populateRiskMatrixSheet($spreadsheet): void
    {
        $matrix = $spreadsheet->getSheetByName('Risk Matrix');
        if ($matrix === null) {
            return;
        }
        for ($likelihood = 1; $likelihood <= 5; $likelihood++) {
            $this->populateRiskMatrixRow($matrix, $likelihood);
        }
    }

    private function populateRiskMatrixRow($matrix, int $likelihood): void
    {
        for ($impact = 1; $impact <= 5; $impact++) {
            $risk = SmkiFr002Risiko::kalkulasiMatriks($likelihood, $impact);
            $cell = Coordinate::stringFromColumnIndex($impact + 2) . ($likelihood + 4);
            $matrix->setCellValue($cell, $risk['kategori']);
            $this->applyStatusStyling($matrix, $cell, $risk['score']);
        }
    }

    private function applyLikelihoodValidation($sheet, int $row): void
    {
        foreach (['G', 'H', 'N', 'O', 'T', 'U'] as $vc) {
            $dv = $sheet->getCell($vc . $row)->getDataValidation();
            $dv->setType(DataValidation::TYPE_LIST);
            $dv->setErrorStyle(DataValidation::STYLE_STOP);
            $dv->setAllowBlank(true);
            $dv->setShowInputMessage(false);
            $dv->setShowErrorMessage(true);
            $dv->setShowDropDown(false);
            $dv->setErrorTitle('Nilai tidak valid');
            $dv->setError('Pilih nilai 1 sampai 5.');
            $dv->setFormula1('"1,2,3,4,5"');
        }
    }

    private function renderRiskItemRow($sheet, int $currentRow, int $itemNo, $item): void
    {
        $rtp = $item->treatmentPlan;
        $sheet->getRowDimension($currentRow)->setRowHeight(-1);

        $sheet->setCellValue('A' . $currentRow, $itemNo);
        $sheet->setCellValueExplicit('B' . $currentRow, (string) $item->nama_aset_proses, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C' . $currentRow, (string) $item->kerawanan_vulnerability, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D' . $currentRow, (string) $item->ancaman_threat, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E' . $currentRow, (string) $item->kategori_cia, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F' . $currentRow, (string) $item->uraian_dampak, DataType::TYPE_STRING);

        $iL = (int) ($item->inherent_likelihood ?: 1);
        $iI = (int) ($item->inherent_impact ?: 1);
        $sheet->setCellValue('G' . $currentRow, $iL);
        $sheet->setCellValue('H' . $currentRow, $iI);
        $sheet->setCellValue('I' . $currentRow, "=(G{$currentRow}*H{$currentRow})");
        $sheet->setCellValue('J' . $currentRow, "=IF(I{$currentRow}>=25,\"Ekstrim\",IF(I{$currentRow}>=16,\"Sangat Tinggi\",IF(I{$currentRow}>=12,\"Tinggi\",IF(I{$currentRow}>=5,\"Menengah\",\"Rendah\"))))");
        $this->applyRiskStyling($sheet, 'I' . $currentRow, 'J' . $currentRow, $iL * $iI);

        $sheet->setCellValueExplicit('K' . $currentRow, (string) $item->existing_control, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('L' . $currentRow, (string) $item->referensi_dokumen, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('M' . $currentRow, (string) $item->kontrol_annex_iso, DataType::TYPE_STRING);

        $cL = (int) ($item->current_likelihood ?: 1);
        $cI = (int) ($item->current_impact ?: 1);
        $sheet->setCellValue('N' . $currentRow, $cL);
        $sheet->setCellValue('O' . $currentRow, $cI);
        $sheet->setCellValue('P' . $currentRow, "=(N{$currentRow}*O{$currentRow})");
        $sheet->setCellValue('Q' . $currentRow, "=IF(P{$currentRow}>=25,\"Ekstrim\",IF(P{$currentRow}>=16,\"Sangat Tinggi\",IF(P{$currentRow}>=12,\"Tinggi\",IF(P{$currentRow}>=5,\"Menengah\",\"Rendah\"))))");
        $sheet->setCellValue('R' . $currentRow, "=IF(P{$currentRow}>=25,\"Kontrol/Transfer/Void\",IF(P{$currentRow}>=16,\"Kontrol/Transfer/Void\",IF(P{$currentRow}>=12,\"Kontrol/Transfer/Void\",IF(P{$currentRow}>=5,\"Kontrol/Transfer/Void\",IF(P{$currentRow}>=1,\"Dapat Diterima\")))))");
        $this->applyRiskStyling($sheet, 'P' . $currentRow, 'Q' . $currentRow, $cL * $cI);
        $this->applyStatusStyling($sheet, 'R' . $currentRow, $cL * $cI);

        $sheet->setCellValueExplicit('S' . $currentRow, (string) ($rtp ? $rtp->opsi_penanggulangan : '-'), DataType::TYPE_STRING);

        $rL = (int) ($item->residual_likelihood ?: 1);
        $rI = (int) ($item->residual_impact ?: 1);
        $sheet->setCellValue('T' . $currentRow, $rL);
        $sheet->setCellValue('U' . $currentRow, $rI);
        $sheet->setCellValue('V' . $currentRow, "=(T{$currentRow}*U{$currentRow})");
        $sheet->setCellValue('W' . $currentRow, "=IF(V{$currentRow}>=25,\"Ekstrim\",IF(V{$currentRow}>=16,\"Sangat Tinggi\",IF(V{$currentRow}>=12,\"Tinggi\",IF(V{$currentRow}>=5,\"Menengah\",\"Rendah\"))))");
        $sheet->setCellValue('X' . $currentRow, "=IF(V{$currentRow}>=25,\"Kontrol/Transfer/Void\",IF(V{$currentRow}>=16,\"Kontrol/Transfer/Void\",IF(V{$currentRow}>=12,\"Kontrol/Transfer/Void\",IF(V{$currentRow}>=5,\"Kontrol/Transfer/Void\",IF(V{$currentRow}>=1,\"Dapat Diterima\")))))");
        $this->applyRiskStyling($sheet, 'V' . $currentRow, 'W' . $currentRow, $rL * $rI);
        $this->applyStatusStyling($sheet, 'X' . $currentRow, $rL * $rI);

        $sheet->setCellValueExplicit('Y' . $currentRow, (string) ($rtp ? $rtp->uraian_rencana : '-'), DataType::TYPE_STRING);
        $sheet->setCellValue('Z' . $currentRow, $this->formatRtpTargetDate($rtp));
        $sheet->setCellValueExplicit('AA' . $currentRow, (string) ($rtp ? $rtp->pic_penanggung_jawab : '-'), DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('AB' . $currentRow, (string) ($rtp ? $rtp->prioritas : '-'), DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('AC' . $currentRow, (string) ($rtp ? $rtp->ownership : '-'), DataType::TYPE_STRING);

        $monStatus = $rtp ? ($rtp->status_monitoring ?: 'Open') : 'Open';
        $sheet->setCellValue('AD' . $currentRow, $monStatus);
        $this->applyMonitoringStyling($sheet, 'AD' . $currentRow, $monStatus);
        $sheet->setCellValueExplicit('AE' . $currentRow, (string) ($rtp ? $rtp->keterangan : '-'), DataType::TYPE_STRING);

        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getFont()->setName('Arial')->setSize(10);
        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A' . $currentRow . ':AE' . $currentRow)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        foreach (['A', 'E', 'G:H', 'N:O', 'S', 'T:U', 'Z', 'AB'] as $colSpec) {
            $range = str_contains($colSpec, ':')
                ? str_replace(':', $currentRow . ':', $colSpec) . $currentRow
                : $colSpec . $currentRow;
            $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $this->applyLikelihoodValidation($sheet, $currentRow);
    }

    private function formatRtpTargetDate($rtp): string
    {
        if (!$rtp || !$rtp->target_selesai) {
            return '-';
        }
        return $rtp->target_selesai instanceof \DateTimeInterface
            ? $rtp->target_selesai->format('d/m/Y')
            : date('d/m/Y', strtotime((string) $rtp->target_selesai));
    }

    private function specimenPath(?SmkiFr002Header $header): ?string
    {
        if (!$header?->nip_pengesah || !$header->nama_pengesah) {
            return null;
        }

        $employee = Pegawai::where('nip', $header->nip_pengesah)->first();
        if (!$employee || mb_strtolower(trim($employee->nama)) !== mb_strtolower(trim($header->nama_pengesah))) {
            return null;
        }

        return app(TteSpecimenService::class)->generate($employee, null, false);
    }

    private function embedFooterSpecimen($sheet, ?SmkiFr002Header $header, int $signDataRow): void
    {
        try {
            $ttePath = $this->specimenPath($header);
            if ($ttePath && is_file($ttePath)) {
                $drawing = new Drawing();
                $drawing->setPath($ttePath);
                $drawing->setHeight(65);
                $drawing->setCoordinates('F' . $signDataRow);
                $drawing->setOffsetX(15);
                $drawing->setOffsetY(10);
                $drawing->setWorksheet($sheet);
            }
        } catch (\Throwable) {
        }
    }
}
