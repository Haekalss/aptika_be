<?php

namespace App\Services\Smki\Concerns;

use App\Models\SmkiBackupRestoreAsset;
use App\Models\SmkiBackupRestoreEntry;
use App\Models\SmkiBackupRestoreReport;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

trait BackupRestoreDocxSectionsTrait
{
    private function updateHeaderParts(ZipArchive $zip, SmkiBackupRestoreReport $report): void
    {
        $meta = [
            $report->nomor_dokumen ?? '',
            $report->nomor_revisi ?? '',
            $report->tanggal_terbit?->format('d/m/Y') ?? '',
        ];
        foreach (['word/header1.xml', 'word/header2.xml'] as $part) {
            $this->updateSingleHeaderPart($zip, $part, $meta);
        }
    }

    private function updateSingleHeaderPart(ZipArchive $zip, string $part, array $meta): void
    {
        $header = $this->requiredPart($zip, $part);
        $hx = $this->docxXPath($header);
        foreach (iterator_to_array($hx->query('//w:tblPr/w:tblpPr|//w:tblPr/w:tblOverlap')) as $floating) {
            $floating->parentNode->removeChild($floating);
        }
        $headerProperties = $hx->query('//w:tblPr')->item(0);
        $alignment = $header->createElementNS(self::W_NS, 'w:jc');
        $alignment->setAttributeNS(self::W_NS, 'w:val', 'center');
        $headerProperties->insertBefore($alignment, $hx->query('w:tblW', $headerProperties)->item(0)->nextSibling);
        $rows = $hx->query('//w:tbl/w:tr');
        foreach ($meta as $index => $value) {
            $cell = $hx->query('w:tc[last()]', $rows->item($index))->item(0);
            $this->setCellText($header, $hx, $cell, $value);
        }
        $zip->addFromString($part, $header->saveXML());
    }

    private function appendix(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, SmkiBackupRestoreReport $report): void
    {
        $section = $xp->query('/w:document/w:body/w:sectPr')->item(0);
        $heading = $xp->query('/w:document/w:body/w:p[starts-with(normalize-space(.), "LAMPIRAN")]')->item(0);
        if (!$heading) {
            throw new RuntimeException('Judul lampiran template FR-030 tidak ditemukan.');
        }
        $properties = $xp->query('w:pPr', $heading)->item(0);
        if (!$properties) {
            $properties = $dom->createElementNS(self::W_NS, 'w:pPr');
            $heading->insertBefore($properties, $heading->firstChild);
        }
        $properties->appendChild($dom->createElementNS(self::W_NS, 'w:pageBreakBefore'));
        $this->trimBlankParagraphSiblings($heading);

        foreach ($report->assets as $assetIndex => $asset) {
            $this->appendAssetAppendixEntries($zip, $dom, $xp, $section, $report, $asset, $assetIndex);
        }
    }

    private function trimBlankParagraphSiblings(DOMNode $heading): void
    {
        $spacer = $heading->previousSibling;
        while ($spacer && $spacer->localName === 'p' && trim($spacer->textContent) === '') {
            $previous = $spacer->previousSibling;
            $spacer->parentNode->removeChild($spacer);
            $spacer = $previous;
        }
        $spacer = $heading->nextSibling;
        while ($spacer && $spacer->localName === 'p' && trim($spacer->textContent) === '') {
            $next = $spacer->nextSibling;
            $spacer->parentNode->removeChild($spacer);
            $spacer = $next;
        }
    }

    private function appendAssetAppendixEntries(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, DOMNode $section, SmkiBackupRestoreReport $report, SmkiBackupRestoreAsset $asset, int $assetIndex): void
    {
        $previousMonth = null;
        $sortedEntries = $asset->entries->sortBy(fn ($entry) => sprintf('%02d-%s', $entry->month, $entry->operation));
        foreach ($sortedEntries as $entry) {
            if ($previousMonth !== $entry->month) {
                $this->insertAssetMonthGroup($dom, $section, $assetIndex, $asset, $entry->month, $report->tahun);
                $previousMonth = $entry->month;
            }
            $this->insertSingleEntryAppendix($zip, $dom, $xp, $section, $report, $entry);
        }
    }

    private function insertAssetMonthGroup(DOMDocument $dom, DOMNode $section, int $assetIndex, SmkiBackupRestoreAsset $asset, int $month, int $tahun): void
    {
        $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $group = $this->paragraph($dom, ($assetIndex + 1) . '. ' . ($asset->nama_aset ?? '') . ' - ' . $months[$month - 1] . ' ' . $tahun);
        $pr = $dom->createElementNS(self::W_NS, 'w:pPr');
        $outline = $dom->createElementNS(self::W_NS, 'w:outlineLvl');
        $outline->setAttributeNS(self::W_NS, 'w:val', '1');
        $pr->appendChild($outline);
        $group->insertBefore($pr, $group->firstChild);
        $section->parentNode->insertBefore($group, $section);
    }

    private function insertSingleEntryAppendix(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, DOMNode $section, SmkiBackupRestoreReport $report, SmkiBackupRestoreEntry $entry): void
    {
        $details = ucfirst($entry->operation) . ' | ' . ($entry->result ? ucfirst($entry->result) : 'Belum lengkap') . ' | ' . ($entry->performed_on?->locale('id')->translatedFormat('j F Y') ?? 'Tanggal belum diisi');
        $section->parentNode->insertBefore($this->paragraph($dom, $details), $section);
        if (filled($entry->notes)) {
            $section->parentNode->insertBefore($this->paragraph($dom, 'Catatan: ' . $entry->notes), $section);
        }
        foreach ($entry->attachments->values() as $fileIndex => $file) {
            $this->insertAttachmentImage($zip, $dom, $xp, $section, $report, $file, $fileIndex);
        }
    }

    private function insertAttachmentImage(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, DOMNode $section, SmkiBackupRestoreReport $report, $file, int $fileIndex): void
    {
        abort_unless($file->disk === 'local' && str_starts_with($file->path, 'smki/backup-restore/' . $report->id . '/') && !str_contains($file->path, '..') && Storage::disk('local')->exists($file->path), 503, 'Bukti kegiatan tidak tersedia.');
        $caption = $this->paragraph($dom, 'Bukti ' . ($fileIndex + 1));
        $this->setAlign($dom, $xp, $caption, 'center');
        $section->parentNode->insertBefore($caption, $section);

        $p = $this->paragraph($dom, '');
        $this->setAlign($dom, $xp, $p, 'center');
        $spacing = $dom->createElementNS(self::W_NS, 'w:spacing');
        foreach (['before' => '0', 'after' => '120', 'line' => '240', 'lineRule' => 'auto'] as $key => $value) {
            $spacing->setAttributeNS(self::W_NS, 'w:' . $key, $value);
        }
        $xp->query('w:pPr', $p)->item(0)->appendChild($spacing);
        $section->parentNode->insertBefore($p, $section);
        $this->embedImage($zip, $dom, $p, Storage::disk('local')->path($file->path), 640);
    }

    private function embedImage(ZipArchive $zip, DOMDocument $dom, DOMNode $paragraph, string $path, int $width): void
    {
        $size = @getimagesize($path);
        if (!$size || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new RuntimeException('Gambar dokumen tidak valid.');
        }
        $extension = $size[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
        $number = ++$this->imageNumber;
        $name = 'fr030_' . $number . '.' . $extension;
        $id = 'rIdFR030_' . $number;
        if (!$zip->addFile($path, 'word/media/' . $name)) {
            throw new RuntimeException('Gagal menyisipkan gambar.');
        }
        $relationship = $this->relationships->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship');
        foreach (['Id' => $id, 'Type' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image', 'Target' => 'media/' . $name] as $key => $value) {
            $relationship->setAttribute($key, $value);
        }
        $this->relationships->documentElement->appendChild($relationship);
        $types = new DOMXPath($this->contentTypes);
        $types->registerNamespace('c', 'http://schemas.openxmlformats.org/package/2006/content-types');
        if (!$types->query('/c:Types/c:Default[@Extension="' . $extension . '"]')->length) {
            $type = $this->contentTypes->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Default');
            $type->setAttribute('Extension', $extension);
            $type->setAttribute('ContentType', $size['mime']);
            $this->contentTypes->documentElement->appendChild($type);
        }
        $scale = min($width / $size[0], 380 / $size[1]);
        $cx = max(1, (int) round($size[0] * $scale * 9525));
        $cy = max(1, (int) round($size[1] * $scale * 9525));
        $drawingId = 10000 + $number;
        $drawing = new DOMDocument;
        $drawing->loadXML('<w:r xmlns:w="' . self::W_NS . '" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="' . $drawingId . '" name="FR030 image ' . $number . '"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="' . $drawingId . '" name="' . $name . '"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="' . $id . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>');
        $paragraph->appendChild($dom->importNode($drawing->documentElement, true));
    }

    private function configureMatrixHeaders(DOMDocument $dom, DOMXPath $xp, DOMElement $matrix): void
    {
        foreach ($xp->query('w:tr[position() <= 2]', $matrix) as $heading) {
            $properties = $xp->query('w:trPr', $heading)->item(0);
            if (!$properties) {
                $properties = $dom->createElementNS(self::W_NS, 'w:trPr');
                $heading->insertBefore($properties, $heading->firstChild);
            }
            $properties->appendChild($dom->createElementNS(self::W_NS, 'w:tblHeader'));
        }
    }

    private function populateMatrixDataRows(DOMDocument $dom, DOMXPath $xp, array $rows, SmkiBackupRestoreReport $report): void
    {
        foreach ($rows as $index => $row) {
            $this->preventRowSplit($dom, $xp, $row);
            $cells = $xp->query('w:tc', $row);
            $asset = $report->assets->get($index);
            $this->setCellText($dom, $xp, $cells->item(0), $asset ? ($index + 1) . '. ' . ($asset->nama_aset ?? '') : '', 'left');
            for ($month = 1; $month <= 12; $month++) {
                $entries = $asset?->entries->where('month', $month)->keyBy('operation');
                $text = $asset ? 'B: ' . $this->summary($entries?->get('backup')) . "\nR: " . $this->summary($entries?->get('restore')) : '';
                $this->setCellText($dom, $xp, $cells->item($month), $text, 'center');
            }
        }
    }

    private function normalizeKeepNextParagraphs(DOMDocument $dom, DOMXPath $xp): void
    {
        foreach ($xp->query('/w:document/w:body//w:p') as $paragraph) {
            $properties = $xp->query('w:pPr', $paragraph)->item(0);
            if (!$properties) {
                $properties = $dom->createElementNS(self::W_NS, 'w:pPr');
                $paragraph->insertBefore($properties, $paragraph->firstChild);
            }
            $keepNext = $xp->query('w:keepNext', $properties)->item(0);
            if (!$keepNext) {
                $keepNext = $dom->createElementNS(self::W_NS, 'w:keepNext');
                $properties->insertBefore($keepNext, $properties->firstChild);
            }
            $keepNext->setAttributeNS(self::W_NS, 'w:val', $xp->query('w:outlineLvl', $properties)->length ? '1' : '0');
        }
    }
}
