<?php

namespace App\Services\Traits;

use App\Models\SmkiKerentananWeb;
use Carbon\Carbon;
use ZipArchive;

/**
 * Helper XML WordprocessingML dasar untuk paket DOCX Checklist Kerentanan Web.
 */
trait KerentananWebDocxXmlTrait
{
    protected function esc(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? $text;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function formatTanggalIndoDocx($date): string
    {
        if (!$date) {
            return '-';
        }

        try {
            $bulan = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $dt = Carbon::parse($date);

            return $dt->day . ' ' . $bulan[$dt->month] . ' ' . $dt->year;
        } catch (\Throwable) {
            return (string) $date;
        }
    }

    protected function cellBordersXml(string $color = '000000', string $sz = '4'): string
    {
        return '<w:tcBorders>'
            . "<w:top w:val=\"single\" w:sz=\"{$sz}\" w:space=\"0\" w:color=\"{$color}\"/>"
            . "<w:left w:val=\"single\" w:sz=\"{$sz}\" w:space=\"0\" w:color=\"{$color}\"/>"
            . "<w:bottom w:val=\"single\" w:sz=\"{$sz}\" w:space=\"0\" w:color=\"{$color}\"/>"
            . "<w:right w:val=\"single\" w:sz=\"{$sz}\" w:space=\"0\" w:color=\"{$color}\"/>"
            . '</w:tcBorders>';
    }

    protected function runXml(string $text, bool $bold = false, int $halfPts = 18, string $color = '000000'): string
    {
        $b = $bold ? '<w:b/><w:bCs/>' : '';

        return '<w:r><w:rPr>'
            . '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>'
            . $b
            . "<w:color w:val=\"{$color}\"/>"
            . "<w:sz w:val=\"{$halfPts}\"/><w:szCs w:val=\"{$halfPts}\"/>"
            . '</w:rPr><w:t xml:space="preserve">' . $this->esc($text) . '</w:t></w:r>';
    }

    protected function paragraphXml(string $runsXml, string $align = 'left', int $before = 20, int $after = 20): string
    {
        return "<w:p><w:pPr><w:spacing w:before=\"{$before}\" w:after=\"{$after}\" w:line=\"240\" w:lineRule=\"auto\"/>"
            . "<w:jc w:val=\"{$align}\"/></w:pPr>{$runsXml}</w:p>";
    }

    protected function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '</Types>';
    }

    protected function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    protected function buildDocumentRelsXml(array $extraRels = []): string
    {
        $items = [
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>',
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>',
            '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>',
        ];
        foreach ($extraRels as $rel) {
            $items[] = $rel;
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . implode('', $items)
            . '</Relationships>';
    }

    protected function buildHeaderXml(SmkiKerentananWeb $record, ?string $logoRelId): string
    {
        $logoCellContent = $logoRelId
            ? '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r>' . $this->inlineImageXml($logoRelId, 1, 68, 68) . '</w:r></w:p>'
            : $this->paragraphXml($this->runXml('DISKOMINFO JABAR', true, 16), 'center');

        $noDoc = $record->no_dokumen ?: 'PKW-0001';
        $rev = $record->no_revisi ?: '0.0';
        $tgl = $this->formatTanggalIndoDocx($record->tanggal_terbit ?: $record->tanggal_penilaian);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="1500"/><w:gridCol w:w="4538"/><w:gridCol w:w="1400"/><w:gridCol w:w="250"/><w:gridCol w:w="1950"/></w:tblGrid>'
            . '<w:tr>'
            . "<w:tc><w:tcPr><w:tcW w:w=\"1500\" w:type=\"dxa\"/><w:vMerge w:val=\"restart\"/><w:vAlign w:val=\"center\"/>{$this->cellBordersXml()}</w:tcPr>{$logoCellContent}</w:tc>"
            . '<w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge w:val="restart"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>'
            . $this->paragraphXml($this->runXml("FORMULIR CHECKLIST KERENTANAN\nAPLIKASI WEB", true, 20), 'center', 20, 20)
            . '</w:tc>'
            . $this->headerMetaCells('No. Dokumen', $noDoc)
            . '</w:tr>'
            . '<w:tr>'
            . '<w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>'
            . $this->headerMetaCells('No. Revisi', $rev)
            . '</w:tr>'
            . '<w:tr>'
            . '<w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>'
            . $this->headerMetaCells('Tanggal Terbit', $tgl)
            . '</w:tr>'
            . '</w:tbl><w:p/></w:hdr>';
    }

    private function headerMetaCells(string $label, string $val): string
    {
        return '<w:tc><w:tcPr><w:tcW w:w="1400" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>'
            . $this->paragraphXml($this->runXml($label, false, 17), 'left', 10, 10) . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="250" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>'
            . $this->paragraphXml($this->runXml(':', false, 17), 'center', 10, 10) . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="1950" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>'
            . $this->paragraphXml($this->runXml($val, true, 17), 'left', 10, 10) . '</w:tc>';
    }

    protected function buildFooterXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="4" w:space="1" w:color="000000"/></w:pBdr><w:jc w:val="left"/></w:pPr>'
            . '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr><w:t xml:space="preserve">Klasifikasi: </w:t></w:r>'
            . '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:b/><w:i/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr><w:t>INTERNAL</w:t></w:r>'
            . '</w:p></w:ftr>';
    }

    protected function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>'
            . '<w:sz w:val="19"/><w:szCs w:val="19"/>'
            . '</w:rPr></w:rPrDefault></w:docDefaults></w:styles>';
    }

    protected function inlineImageXml(string $relId, int $docPrId, int $widthPx, int $heightPx): string
    {
        $cx = $widthPx * 9525;
        $cy = $heightPx * 9525;

        return '<w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
            . "<wp:extent cx=\"{$cx}\" cy=\"{$cy}\"/>"
            . '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . "<wp:docPr id=\"{$docPrId}\" name=\"img_{$docPrId}\"/>"
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"/></wp:cNvGraphicFramePr>'
            . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . "<pic:nvPicPr><pic:cNvPr id=\"{$docPrId}\" name=\"img.png\"/><pic:cNvPicPr/></pic:nvPicPr>"
            . "<pic:blipFill><a:blip r:embed=\"{$relId}\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>"
            . "<pic:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></pic:spPr>"
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>';
    }

    protected function registerPngPart(ZipArchive $zip, string $sourcePath, string $targetName, string $relId): ?array
    {
        if (!is_file($sourcePath)) {
            return null;
        }
        $bytes = @file_get_contents($sourcePath);
        $size = $bytes ? @getimagesize($sourcePath) : false;
        if (!$bytes || !$size || $size[0] <= 0) {
            return null;
        }
        $zip->addFromString("word/media/{$targetName}", $bytes);

        return [
            'relId' => $relId,
            'relXml' => "<Relationship Id=\"{$relId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"media/{$targetName}\"/>",
            'width' => (int) $size[0],
            'height' => (int) $size[1],
        ];
    }
}
