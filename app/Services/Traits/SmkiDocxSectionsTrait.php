<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

trait SmkiDocxSectionsTrait
{
    protected function fillHeaderOptions(DOMDocument $dom, DOMXPath $xpath, DOMNode $headerTable, array $options): void
    {
        $headerRows = $xpath->query('w:tr', $headerTable);
        $fields = [
            0 => $options['no_dokumen'] ?? '',
            1 => $options['no_revisi'] ?? '',
            2 => $options['tanggal_berlaku'] ?? '',
        ];
        foreach ($fields as $rowIdx => $val) {
            $row = $val !== '' ? $headerRows->item($rowIdx) : null;
            if ($row) {
                $this->setRowCellText($dom, $xpath, $row, 4, (string) $val);
            }
        }
    }

    protected function prepareCleanTemplateRow(DOMXPath $xpath, DOMNode $dataTable, $rows): DOMNode
    {
        $templateRow = $rows->item(1)->cloneNode(true);
        foreach ($xpath->query('.//w:vMerge', $templateRow) as $vm) {
            $vm->parentNode->removeChild($vm);
        }
        for ($i = $rows->length - 1; $i >= 1; $i--) {
            $dataTable->removeChild($rows->item($i));
        }

        return $templateRow;
    }

    protected function populateSoftwareGroups(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $dataTable,
        DOMNode $templateRow,
        array $groups
    ): void {
        if (empty($groups)) {
            $this->appendSoftwareRow($dom, $xpath, $dataTable, $templateRow, ['1.', '-', '-', '-', '-', '-'], 1, true);
            return;
        }

        foreach ($groups as $nomorKelompok => $groupItems) {
            $groupCount = count($groupItems);
            foreach ($groupItems as $subIdx => $item) {
                $isFirst = ($subIdx === 0);
                $cellData = $this->extractSoftwareRowCells($item, $nomorKelompok, $isFirst);
                $this->appendSoftwareRow($dom, $xpath, $dataTable, $templateRow, $cellData, $groupCount, $isFirst);
            }
        }
    }

    private function appendSoftwareRow(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $dataTable,
        DOMNode $templateRow,
        array $cellData,
        int $groupCount,
        bool $isFirstInGroup
    ): void {
        $newRow = $templateRow->cloneNode(true);
        $cells = $xpath->query('w:tc', $newRow);
        foreach ($cellData as $cIdx => $val) {
            $cell = $cells->item($cIdx);
            if (!$cell) {
                continue;
            }
            $this->formatSoftwareCell($dom, $xpath, $cell, $val, $cIdx, $groupCount, $isFirstInGroup);
        }
        $dataTable->appendChild($newRow);
    }

    private function formatSoftwareCell(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $cell,
        string $value,
        int $cIdx,
        int $groupCount,
        bool $isFirstInGroup
    ): void {
        if ($cIdx === 0 && $groupCount > 1) {
            $this->applyVMerge($dom, $xpath, $cell, $isFirstInGroup);
        }
        $this->setCellText($dom, $xpath, $cell, $value);
        if ($cIdx === 4) {
            $run = $xpath->query('.//w:r', $cell)->item(0);
            if ($run) {
                $this->applyRunFont($dom, $xpath, $run, 'Arial', 9);
            }
        }
    }

    private function extractSoftwareRowCells($item, $nomorKelompok, bool $isFirstInGroup): array
    {
        $arr = is_array($item) ? $item : (is_object($item) ? (array) $item : []);

        return [
            $isFirstInGroup ? (string) $nomorKelompok . '.' : '',
            $this->readProp($item, $arr, 'nama_software'),
            $this->readNestedProp($item, $arr, 'tipe_software', 'tipeSoftware', 'nama_tipe_software'),
            $this->readProp($item, $arr, 'versi'),
            $this->readNestedProp($item, $arr, 'penyedia_barang', 'penyediaBarang', 'nama_penyedia_barang'),
            $this->readNestedProp($item, $arr, 'kategori', 'kategori', 'nama_kategori'),
        ];
    }

    private function readProp($item, array $arr, string $field): string
    {
        $val = is_object($item) ? ($item->{$field} ?? '') : ($arr[$field] ?? '');

        return (string) ($val ?: '-');
    }

    private function readNestedProp($item, array $arr, string $snakeKey, string $camelKey, string $subKey): string
    {
        $rel = is_object($item) ? ($item->{$camelKey} ?? null) : ($arr[$snakeKey] ?? null);
        if (is_scalar($rel)) {
            return (string) ($rel ?: '-');
        }
        $sub = is_object($rel) ? ($rel->{$subKey} ?? '') : (is_array($rel) ? ($rel[$subKey] ?? '') : '');

        return (string) ($sub ?: '-');
    }

    protected function groupItems($items): array
    {
        $groups = [];
        $autoNo = 1;
        foreach ($items as $item) {
            $raw = is_object($item) ? ($item->nomor_kelompok ?? null) : ($item['nomor_kelompok'] ?? null);
            $key = ((int) $raw) > 0 ? (int) $raw : $autoNo++;
            $groups[$key][] = $item;
        }
        ksort($groups);

        return $groups;
    }

    private function applyVMerge(DOMDocument $dom, DOMXPath $xpath, DOMNode $cell, bool $isFirst): void
    {
        foreach ($xpath->query('.//w:vMerge', $cell) as $vm) {
            $vm->parentNode->removeChild($vm);
        }
        $tcPr = $xpath->query('w:tcPr', $cell)->item(0)
            ?: $cell->insertBefore($dom->createElement('w:tcPr'), $cell->firstChild);
        $vMerge = $dom->createElement('w:vMerge');
        if ($isFirst) {
            $vMerge->setAttribute('w:val', 'restart');
        }
        $tcPr->appendChild($vMerge);
    }

    protected function applyRunFont(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $runNode,
        string $fontName,
        int $fontSize
    ): void {
        $rPr = $xpath->query('w:rPr', $runNode)->item(0)
            ?: $runNode->insertBefore($dom->createElement('w:rPr'), $runNode->firstChild);

        foreach ($xpath->query('w:rFonts|w:sz|w:szCs', $rPr) as $old) {
            $rPr->removeChild($old);
        }

        $rFonts = $dom->createElement('w:rFonts');
        $rFonts->setAttribute('w:ascii', $fontName);
        $rFonts->setAttribute('w:hAnsi', $fontName);
        $rFonts->setAttribute('w:cs', $fontName);
        $rPr->insertBefore($rFonts, $rPr->firstChild);

        $halfPoints = (string) ($fontSize * 2);
        foreach (['w:sz', 'w:szCs'] as $tag) {
            $el = $dom->createElement($tag);
            $el->setAttribute('w:val', $halfPoints);
            $rPr->appendChild($el);
        }
    }
}
