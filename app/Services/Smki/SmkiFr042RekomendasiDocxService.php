<?php

namespace App\Services\Smki;

use App\Models\SmkiFr042Rekomendasi;
use App\Services\Traits\KerentananWebDocxXmlTrait;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class SmkiFr042RekomendasiDocxService
{
    use KerentananWebDocxXmlTrait;

    public function generateDocx(SmkiFr042Rekomendasi $record): string
    {
        $record->loadMissing('items');
        $tempDir = storage_path('app/temp');
        File::ensureDirectoryExists($tempDir);

        $safeDoc = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
        $outputPath = $tempDir . '/FR042_' . $safeDoc . '_' . uniqid() . '.docx';

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip DOCX FR-042.');
        }

        try {
            $logoMeta = $this->registerPngPart($zip, resource_path('templates/logo-jabar.png'), 'logo_jabar.png', 'rIdLogo');
            if ($logoMeta) {
                $headerRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . $logoMeta['relXml']
                    . '</Relationships>';
                $zip->addFromString('word/_rels/header1.xml.rels', $headerRels);
            }

            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
            $zip->addFromString('word/styles.xml', $this->buildStylesXml());
            $zip->addFromString('word/header1.xml', $this->buildFr042HeaderXml($record, $logoMeta['relId'] ?? null));
            $zip->addFromString('word/footer1.xml', $this->buildFooterXml());
            $zip->addFromString('word/document.xml', $this->buildDocumentXml($record));

            if (!$zip->close()) {
                throw new RuntimeException('Gagal menyimpan paket DOCX FR-042.');
            }

            return $outputPath;
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($outputPath);
            throw $e;
        }
    }

    private function buildFr042HeaderXml(SmkiFr042Rekomendasi $record, ?string $logoRelId): string
    {
        $logoCell = $logoRelId
            ? '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r>' . $this->inlineImageXml($logoRelId, 1, 68, 68) . '</w:r></w:p>'
            : $this->paragraphXml($this->runXml('DISKOMINFO JABAR', true, 16), 'center');

        $noDoc = $record->no_dokumen ?: 'FR-042-0001';
        $rev = $record->no_revisi ?: '0.0';
        $tgl = $this->formatTanggalIndoDocx($record->tanggal_terbit ?: $record->tanggal_penilaian);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="1500"/><w:gridCol w:w="4538"/><w:gridCol w:w="1400"/><w:gridCol w:w="250"/><w:gridCol w:w="1950"/></w:tblGrid>'
            . '<w:tr>'
            . "<w:tc><w:tcPr><w:tcW w:w=\"1500\" w:type=\"dxa\"/><w:vMerge w:val=\"restart\"/><w:vAlign w:val=\"center\"/>{$this->cellBordersXml()}</w:tcPr>{$logoCell}</w:tc>"
            . '<w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge w:val="restart"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>'
            . $this->paragraphXml($this->runXml("FORMULIR REKOMENDASI MINIMUM\nKEAMANAN APLIKASI (FR-042)", true, 19), 'center', 20, 20)
            . '</w:tc>'
            . $this->hdrMeta('No. Dokumen', $noDoc)
            . '</w:tr>'
            . '<w:tr><w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc><w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>' . $this->hdrMeta('No. Revisi', $rev) . '</w:tr>'
            . '<w:tr><w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc><w:tc><w:tcPr><w:tcW w:w="4538" w:type="dxa"/><w:vMerge/>' . $this->cellBordersXml() . '</w:tcPr><w:p/></w:tc>' . $this->hdrMeta('Tanggal Terbit', $tgl) . '</w:tr>'
            . '</w:tbl><w:p/></w:hdr>';
    }

    private function hdrMeta(string $label, string $val): string
    {
        return '<w:tc><w:tcPr><w:tcW w:w="1400" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>' . $this->paragraphXml($this->runXml($label, false, 17), 'left', 10, 10) . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="250" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>' . $this->paragraphXml($this->runXml(':', false, 17), 'center', 10, 10) . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="1950" w:type="dxa"/><w:vAlign w:val="center"/>' . $this->cellBordersXml() . '</w:tcPr>' . $this->paragraphXml($this->runXml($val, true, 17), 'left', 10, 10) . '</w:tc>';
    }

    private function buildDocumentXml(SmkiFr042Rekomendasi $record): string
    {
        $metaRows = '';
        foreach ([
            ['Nama Instansi', $record->nama_instansi ?: 'Dinas Komunikasi dan Informatika Provinsi Jawa Barat'],
            ['Nama Aplikasi', $record->nama_aplikasi ?: '-'],
            ['PIC', $record->pic ?: '-'],
            ['Jabatan', $record->jabatan ?: '-'],
            ['Tanggal Penilaian', $this->formatTanggalIndoDocx($record->tanggal_penilaian)],
        ] as [$k, $v]) {
            $metaRows .= '<w:tr>' . $this->cell($k, 2300, true) . $this->cell(':', 300, true, 'center') . $this->cell($v, 7038, false) . '</w:tr>';
        }

        $metaTable = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="2300"/><w:gridCol w:w="300"/><w:gridCol w:w="7038"/></w:tblGrid>' . $metaRows . '</w:tbl>';

        $spacer = '<w:p><w:pPr><w:spacing w:before="80" w:after="80"/></w:pPr></w:p>';

        $tblRows = '<w:tr><w:trPr><w:tblHeader/></w:trPr>'
            . $this->cell('No.', 520, true, 'center', 'E8EEF5')
            . $this->cell('Rekomendasi Minimum Keamanan', 4738, true, 'left', 'E8EEF5', 2)
            . $this->cell('Checklist Penerapan', 2280, true, 'center', 'E8EEF5')
            . $this->cell('Evidence', 2100, true, 'left', 'E8EEF5')
            . '</w:tr>';

        $lastCat = null;
        foreach ($record->items as $item) {
            if ($lastCat !== $item->kode_kategori) {
                $lastCat = $item->kode_kategori;
                $tblRows .= '<w:tr>'
                    . $this->cell($item->kode_kategori, 520, true, 'center', 'F1F5F9')
                    . $this->cell($item->nama_kategori, 9118, true, 'left', 'F1F5F9', 4)
                    . '</w:tr>';
            }
            $st = (string) $item->checklist_penerapan;
            $chk = ($st === 'Done' ? '☒' : '☐') . ' Done  ' . ($st === 'Not Done' ? '☒' : '☐') . ' Not Done  ' . ($st === 'N/A' ? '☒' : '☐') . ' N/A';
            $tblRows .= '<w:tr>'
                . $this->cell('', 520, false, 'center')
                . $this->cell((string) $item->no_item, 520, false, 'center')
                . $this->cell((string) $item->rekomendasi, 4218, false, 'left')
                . $this->cell($chk, 2280, false, 'left')
                . $this->cell((string) ($item->evidence ?: ''), 2100, false, 'left')
                . '</w:tr>';
        }

        $checkTable = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $this->cellBordersXml() . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="520"/><w:gridCol w:w="520"/><w:gridCol w:w="4218"/><w:gridCol w:w="2280"/><w:gridCol w:w="2100"/></w:tblGrid>'
            . $tblRows . '</w:tbl>';

        $sectPr = '<w:sectPr><w:headerReference w:type="default" r:id="rId2"/><w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1950" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<w:body>{$metaTable}{$spacer}{$checkTable}{$sectPr}</w:body></w:document>";
    }

    private function cell(string $text, int $width, bool $bold, string $align = 'left', ?string $fill = null, int $span = 1): string
    {
        $shd = $fill ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$fill}\"/>" : '';
        $sp = $span > 1 ? "<w:gridSpan w:val=\"{$span}\"/>" : '';
        $mar = '<w:tcMar><w:top w:w="65" w:type="dxa"/><w:bottom w:w="65" w:type="dxa"/><w:left w:w="90" w:type="dxa"/><w:right w:w="90" w:type="dxa"/></w:tcMar>';
        return "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$sp}{$this->cellBordersXml()}{$shd}{$mar}<w:vAlign w:val=\"top\"/></w:tcPr>"
            . $this->paragraphXml($this->runXml($text, $bold, 17), $align) . '</w:tc>';
    }
}
