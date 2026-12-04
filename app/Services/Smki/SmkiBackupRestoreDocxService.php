<?php

namespace App\Services\Smki;

use App\Models\SmkiBackupRestoreEntry;
use App\Models\SmkiBackupRestoreReport;
use App\Services\Concerns\FillsDocxTemplate;
use App\Services\Smki\Concerns\BackupRestoreDocxSectionsTrait;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

class SmkiBackupRestoreDocxService
{
    use FillsDocxTemplate;
    use BackupRestoreDocxSectionsTrait;

    private DOMDocument $relationships;
    private DOMDocument $contentTypes;
    private int $imageNumber = 0;

    public function __construct(private readonly BackupRestoreSpecimenService $specimens) {}

    public function generateDocx(SmkiBackupRestoreReport $report): string
    {
        $report->loadMissing('assets.entries.attachments');
        $template = resource_path('templates/FR-030 Formulir Berita Acara Backup.docx');
        if (!is_file($template)) {
            throw new RuntimeException('Template FR-030 tidak ditemukan.');
        }
        $directory = storage_path('app/private/fr030-exports');
        File::ensureDirectoryExists($directory);
        $temp = tempnam($directory, 'FR030_');
        if ($temp === false) {
            throw new RuntimeException('Direktori ekspor tidak tersedia.');
        }
        $output = $temp . '.docx';
        if (!rename($temp, $output)) {
            @unlink($temp);
            throw new RuntimeException('Gagal membuat file ekspor.');
        }

        $zip = new ZipArchive;
        $opened = false;
        try {
            if (!copy($template, $output) || $zip->open($output) !== true) {
                throw new RuntimeException('Gagal membuka template FR-030.');
            }
            $opened = true;
            $this->processArchive($zip, $report);
            if (!$zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan paket DOCX.');
            }
            $opened = false;

            return $output;
        } catch (Throwable $error) {
            if ($opened) {
                $zip->close();
            }
            @unlink($output);
            throw $error;
        }
    }

    private function processArchive(ZipArchive $zip, SmkiBackupRestoreReport $report): void
    {
        $this->imageNumber = 0;
        $this->relationships = $this->requiredPart($zip, 'word/_rels/document.xml.rels');
        $this->contentTypes = $this->requiredPart($zip, '[Content_Types].xml');
        $dom = $this->requiredPart($zip, 'word/document.xml');
        $xp = $this->docxXPath($dom);
        $tables = $xp->query('/w:document/w:body/w:tbl');
        if ($tables->length !== 2) {
            throw new RuntimeException('Struktur template FR-030 berubah.');
        }

        $matrix = $tables->item(0);
        $yearCell = $xp->query('w:tr[1]/w:tc[last()]', $matrix)->item(0);
        $this->setCellText($dom, $xp, $yearCell, 'Tahun: ' . $report->tahun . ($report->status === 'draft' ? ' - DRAF' : ''), 'center');
        $this->configureMatrixHeaders($dom, $xp, $matrix);
        $templateSlots = $xp->query('w:tr', $matrix)->length - 2;
        $rows = $this->ensureDataRows($xp, $matrix, 2, max($templateSlots, $report->assets->count()));
        $this->populateMatrixDataRows($dom, $xp, $rows, $report);

        $legend = $this->paragraph($dom, 'B = Backup; R = Restore; ✓ = Berhasil; × = Gagal; – = Belum dicatat; ? = Belum lengkap (Draf).');
        $matrix->parentNode->insertBefore($legend, $matrix->nextSibling);
        $this->signatories($zip, $dom, $xp, $tables->item(1), $report);
        $this->appendix($zip, $dom, $xp, $report);
        $this->normalizeKeepNextParagraphs($dom, $xp);

        foreach ($xp->query('/w:document/w:body/w:tbl[2]/w:tr[1]//w:keepNext') as $keepNext) {
            $keepNext->setAttributeNS(self::W_NS, 'w:val', '1');
        }
        foreach ($xp->query('/w:document/w:body/w:p[w:r/w:drawing]/preceding-sibling::w:p[1]/w:pPr/w:keepNext') as $keepNext) {
            $keepNext->setAttributeNS(self::W_NS, 'w:val', '1');
        }
        $xp->query('/w:document/w:body/w:p[starts-with(normalize-space(.), "LAMPIRAN")]/w:pPr/w:keepNext')->item(0)->setAttributeNS(self::W_NS, 'w:val', '1');

        $firstHeader = $xp->query('//w:sectPr/w:headerReference[@w:type="first"]')->item(0);
        $defaultHeader = $xp->query('//w:sectPr/w:headerReference[@w:type="default"]')->item(0);
        $defaultHeader->setAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'r:id', $firstHeader->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id'));

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $this->updateHeaderParts($zip, $report);
        $zip->addFromString('word/_rels/document.xml.rels', $this->relationships->saveXML());
        $zip->addFromString('[Content_Types].xml', $this->contentTypes->saveXML());
    }

    private function requiredPart(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        $dom = new DOMDocument;
        if ($xml === false || !$dom->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Bagian DOCX tidak valid: ' . $name);
        }
        return $dom;
    }

    private function summary(?SmkiBackupRestoreEntry $entry): string
    {
        if (!$entry) {
            return '–';
        }
        $symbol = !$entry->result || !$entry->performed_on ? '?' : ($entry->result === 'berhasil' ? '✓' : '×');
        return $symbol . ($entry->performed_on ? ' ' . $entry->performed_on->format('d/m') : '');
    }

    private function paragraph(DOMDocument $dom, string $text): DOMNode
    {
        $p = $dom->createElementNS(self::W_NS, 'w:p');
        $p->appendChild($this->makeRun($dom, $text));
        return $p;
    }

    private function signatories(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, DOMNode $table, SmkiBackupRestoreReport $report): void
    {
        $spacer = $table->previousSibling;
        while ($spacer && $spacer->localName === 'p' && trim($spacer->textContent) === '' && !$xp->query('.//w:drawing|w:pPr/w:sectPr', $spacer)->length) {
            $previous = $spacer->previousSibling;
            $spacer->parentNode->removeChild($spacer);
            $spacer = $previous;
        }
        $row = $xp->query('w:tr[2]', $table)->item(0);
        foreach (iterator_to_array($xp->query('w:trPr/w:trHeight', $row)) as $height) {
            $height->parentNode->removeChild($height);
        }
        $this->preventRowSplit($dom, $xp, $row);
        foreach (['pelaksana', 'penanggung-jawab'] as $index => $role) {
            $cell = $xp->query('w:tc', $row)->item($index);
            $this->renderSignatoryCell($zip, $dom, $xp, $cell, $report, $role);
        }
    }

    private function renderSignatoryCell(ZipArchive $zip, DOMDocument $dom, DOMXPath $xp, DOMNode $cell, SmkiBackupRestoreReport $report, string $role): void
    {
        foreach (iterator_to_array($xp->query('w:p', $cell)) as $p) {
            $cell->removeChild($p);
        }
        $p = $this->paragraph($dom, '');
        $this->setAlign($dom, $xp, $p, 'center');
        $spacing = $dom->createElementNS(self::W_NS, 'w:spacing');
        foreach (['before' => '60', 'after' => '60', 'line' => '240', 'lineRule' => 'auto'] as $key => $value) {
            $spacing->setAttributeNS(self::W_NS, 'w:' . $key, $value);
        }
        $xp->query('w:pPr', $p)->item(0)->appendChild($spacing);
        $cell->appendChild($p);
        $path = $this->specimens->imagePath($report, $role);
        if ($path) {
            $this->embedImage($zip, $dom, $p, $path, 200);
        } else {
            $p->appendChild($this->makeRun($dom, 'Belum dipilih'));
        }
    }
}
