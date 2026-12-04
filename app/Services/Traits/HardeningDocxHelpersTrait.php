<?php

namespace App\Services\Traits;

use App\Models\SmkiFormulirHardening;
use App\Services\TteResolverService;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

trait HardeningDocxHelpersTrait
{
    protected function configurePageLayout(DOMXPath $xpath): void
    {
        foreach ($xpath->query('//w:tblPr/w:tblpPr') as $tblpPr) {
            $tblpPr->parentNode->removeChild($tblpPr);
        }

        foreach ($xpath->query('//w:sectPr/w:pgMar') as $m) {
            $m->setAttribute('w:top', '1100');
            $m->setAttribute('w:bottom', '850');
            $m->setAttribute('w:left', '1100');
            $m->setAttribute('w:right', '1100');
            $m->setAttribute('w:header', '500');
            $m->setAttribute('w:footer', '500');
        }
    }

    protected function fillAssetSummaryTable(
        DOMXPath $xpath,
        DOMDocument $dom,
        DOMElement $table0,
        SmkiFormulirHardening $form
    ): void {
        $rows0 = $xpath->query('w:tr', $table0);
        $values = [
            0 => $form->nomor_aset ?: '-',
            1 => $form->jenis_aset ?: 'Laptop/PC',
            2 => $form->merek_tipe ?: '-',
        ];
        foreach ($values as $rowIdx => $val) {
            $row = $rows0->item($rowIdx);
            if ($row) {
                $this->setRowCellText($dom, $xpath, $row, 2, $val);
            }
        }
        $this->compactTableRows($xpath, $dom, $table0, 20);
    }

    protected function fillChecklistTable(
        DOMXPath $xpath,
        DOMDocument $dom,
        DOMElement $table1,
        SmkiFormulirHardening $form
    ): void {
        $rows1 = $xpath->query('w:tr', $table1);
        $checklists = $form->checklists()->orderBy('urutan', 'asc')->get();

        $checkIdx = 0;
        for ($ri = 1; $ri < $rows1->length; $ri++) {
            $cells = $xpath->query('w:tc', $rows1->item($ri));
            $item = $this->isDataChecklistRow($cells) ? ($checklists[$checkIdx] ?? null) : null;
            if (!$item) {
                continue;
            }
            $checkIdx++;
            $isPass = in_array(
                strtolower(trim((string) $item->checklist)),
                ['pass', 'sesuai', 'ada', '1', 'true', 'ya'],
                true
            );
            $this->setCellText($dom, $xpath, $cells->item(2), $isPass ? '✓' : '-');
            $this->setCellText($dom, $xpath, $cells->item(3), $item->keterangan ?: '-');
        }

        $this->compactTableRows($xpath, $dom, $table1, 19);
    }

    private function isDataChecklistRow($cells): bool
    {
        $cell0Text = $cells->length >= 4 ? trim((string) $cells->item(0)->textContent) : '0';

        return !is_numeric($cell0Text);
    }

    protected function appendSignatureSection(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMElement $table1,
        SmkiFormulirHardening $form
    ): void {
        $dateRaw = $form->tanggal_pengesahan ?: ($form->tanggal_check ?: now());
        $kotaTanggal = ($form->kota ?: 'Bandung') . ', ' . Carbon::parse($dateRaw)->translatedFormat('d F Y');
        $auditorName = $form->nama_auditor ?: 'Tim IT Security';
        $auditorRawNip = trim((string) $form->nip_auditor);
        $auditorNip = $auditorRawNip !== '' ? 'NIP. ' . $auditorRawNip : '';

        $ttePath = app(TteResolverService::class)->imagePath($auditorRawNip, $auditorName);

        $this->removeNodesAfterTable($xpath, $table1);
        $this->insertSignatureFragment($dom, $xpath, $kotaTanggal, $auditorName, $auditorNip, $ttePath !== null);

        if ($ttePath !== null) {
            $this->insertAuditorTte($zip, $dom, $xpath, $auditorName, $ttePath);
        }
    }

    private function insertSignatureFragment(
        DOMDocument $dom,
        DOMXPath $xpath,
        string $kotaTanggal,
        string $auditorName,
        string $auditorNip,
        bool $hasTte
    ): void {
        $sectPr = $xpath->query('/w:document/w:body/w:sectPr')->item(0);
        $frag = $dom->createDocumentFragment();
        $frag->appendXML($this->buildSignatureTableXml($kotaTanggal, $auditorName, $auditorNip, $hasTte));
        $body = $dom->getElementsByTagName('body')->item(0);
        $sectPr ? $sectPr->parentNode->insertBefore($frag, $sectPr) : $body->appendChild($frag);
    }

    private function removeNodesAfterTable(DOMXPath $xpath, DOMElement $table1): void
    {
        foreach (iterator_to_array($xpath->query('following-sibling::*[local-name()!="sectPr"]', $table1)) as $rem) {
            $rem->parentNode->removeChild($rem);
        }
    }

    private function insertAuditorTte(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        string $auditorName,
        string $ttePath
    ): void {
        foreach ($xpath->query('//w:tc//w:p') as $p) {
            if (!str_contains($p->textContent, '( ' . $auditorName . ' )')) {
                continue;
            }
            $imgPara = $this->tteImageParagraph($dom, 'left');
            if ($this->insertImageIntoParagraph($zip, $dom, $xpath, $imgPara, $ttePath, 240)) {
                $p->parentNode->insertBefore($imgPara, $p);
                $p->parentNode->removeChild($p);
            }
            return;
        }
    }

    protected function updateHeaderAndFooterParts(ZipArchive $zip, SmkiFormulirHardening $form): void
    {
        foreach (['word/header1.xml', 'word/header2.xml', 'word/header3.xml'] as $headerFile) {
            $this->updateSingleHeaderFile($zip, $headerFile, $form);
        }

        $cleanFooterXml = $this->getCleanFooterXml();
        foreach (['word/footer1.xml', 'word/footer2.xml', 'word/footer3.xml'] as $footerFile) {
            if ($zip->locateName($footerFile) !== false) {
                $zip->addFromString($footerFile, $cleanFooterXml);
            }
        }
    }

    private function updateSingleHeaderFile(ZipArchive $zip, string $headerFile, SmkiFormulirHardening $form): void
    {
        $hDom = $this->loadPart($zip, $headerFile);
        if (!$hDom) {
            return;
        }
        $hXpath = $this->docxXPath($hDom);
        foreach ($hXpath->query('//w:tc') as $tc) {
            $replacement = $this->resolveHeaderReplacement(trim((string) $tc->textContent), $form);
            $hp = $replacement !== null ? $hXpath->query('.//w:p', $tc)->item(0) : null;
            if ($hp) {
                $this->setParagraphText($hDom, $hXpath, $hp, $replacement);
            }
        }
        $zip->addFromString($headerFile, $hDom->saveXML());
    }

    private function resolveHeaderReplacement(string $cellText, SmkiFormulirHardening $form): ?string
    {
        if (str_contains($cellText, 'FR-047') && !str_contains($cellText, 'FORMULIR HARDENING')) {
            return $form->no_dokumen ?: null;
        }
        if ($cellText === '0.0') {
            return $form->no_revisi ?: null;
        }
        if (str_contains($cellText, '24 Oktober 2024') && $form->tanggal_terbit) {
            return Carbon::parse($form->tanggal_terbit)->translatedFormat('d F Y');
        }

        return null;
    }
}
