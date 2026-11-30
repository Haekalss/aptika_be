<?php

namespace App\Services\Traits;

use App\Services\TteResolverService;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

trait LaporanKerusakanSignatureTrait
{
    protected function fillSignatureTable(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMElement $ttdTable,
        string $disusunNama,
        string $disusunNip,
        string $mengetahuiNama,
        string $mengetahuiNip,
        string $tanggalTtd
    ): void {
        $ttdRows = $xpath->query('w:tr', $ttdTable);
        $cell0 = $ttdRows->item(0) ? $xpath->query('w:tc', $ttdRows->item(0))->item(0) : null;
        if ($cell0) {
            $this->replaceTextInCell($xpath, $cell0, 'Bandung, …………………..', 'Bandung, ' . $tanggalTtd);
        }

        $row1 = $ttdRows->item(1);
        if (!$row1) {
            return;
        }
        $cells1 = $xpath->query('w:tc', $row1);
        if ($cells1->item(0)) {
            $this->fillSignatureInCell($zip, $dom, $xpath, $cells1->item(0), $disusunNip, $disusunNama);
        }
        if ($cells1->item(2)) {
            $this->fillSignatureInCell($zip, $dom, $xpath, $cells1->item(2), $mengetahuiNip, $mengetahuiNama);
        }
    }

    protected function replaceTextInCell(DOMXPath $xpath, $cell, string $search, string $replace): void
    {
        $textNodes = $xpath->query('.//w:t', $cell);
        foreach ($textNodes as $tNode) {
            if (str_contains($tNode->nodeValue, $search)) {
                $tNode->nodeValue = str_replace($search, $replace, $tNode->nodeValue);
                return;
            }
        }
        $this->replaceJoinedCellText($textNodes, $search, $replace);
    }

    private function replaceJoinedCellText($textNodes, string $search, string $replace): void
    {
        $joined = '';
        foreach ($textNodes as $tNode) {
            $joined .= $tNode->nodeValue;
        }
        if (!str_contains($joined, $search)) {
            return;
        }
        $textNodes->item(0)->nodeValue = str_replace($search, $replace, $joined);
        for ($k = 1; $k < $textNodes->length; $k++) {
            $textNodes->item($k)->nodeValue = '';
        }
    }

    protected function fillSignatureInCell(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $cell,
        string $nip,
        string $nama
    ): void {
        $nama = trim($nama);
        $nip = trim($nip);
        $target = $this->findSignaturePlaceholderInCell($xpath, $cell);

        if (!$target) {
            $display = $nama ?: '………………………………..';
            $this->replaceTextInCell($xpath, $cell, '(………………………………..)', "({$display})");
            return;
        }

        $path = ($nip . $nama !== '') ? app(TteResolverService::class)->imagePath($nip, $nama) : null;
        if (!$path || !$this->embedCellTteImage($zip, $dom, $xpath, $cell, $target, $path)) {
            $this->renderTextSignature($dom, $xpath, $target, $nama, $nip);
        }
    }

    private function embedCellTteImage(
        ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $cell,
        DOMNode $target,
        string $path
    ): bool {
        $this->removeEmptyParagraphsInCell($xpath, $cell, $target);
        $imgPara = $this->tteImageParagraph($dom);
        if (!$this->insertImageIntoParagraph($zip, $dom, $xpath, $imgPara, $path, 280)) {
            return false;
        }
        $target->parentNode->insertBefore($imgPara, $target);
        $target->parentNode->removeChild($target);

        return true;
    }

    private function findSignaturePlaceholderInCell(DOMXPath $xpath, DOMNode $cell): ?DOMNode
    {
        foreach ($xpath->query('.//w:p', $cell) as $p) {
            if (preg_match('/\([….]/u', trim($p->textContent))) {
                return $p;
            }
        }

        return null;
    }

    private function tteImageParagraph(DOMDocument $dom, ?string $align = 'center'): DOMElement
    {
        $p = $dom->createElementNS(self::W_NS, 'w:p');
        $pPr = $dom->createElementNS(self::W_NS, 'w:pPr');
        $jc = $dom->createElementNS(self::W_NS, 'w:jc');
        $jc->setAttributeNS(self::W_NS, 'w:val', $align);
        $pPr->appendChild($jc);
        $p->appendChild($pPr);

        $run = $dom->createElementNS(self::W_NS, 'w:r');
        $run->appendChild(TteResolverService::createWordDrawingXml(
            $dom,
            'rIdTtePembuat',
            1001,
            'Spesimen TTE Pembuat',
            135,
            60
        ));
        $p->appendChild($run);

        return $p;
    }

    private function removeEmptyParagraphsInCell(DOMXPath $xpath, DOMNode $cell, DOMNode $target): void
    {
        foreach (iterator_to_array($xpath->query('.//w:p', $cell)) as $p) {
            if ($p !== $target && trim($p->textContent) === '') {
                $p->parentNode->removeChild($p);
            }
        }
    }

    private function renderTextSignature(
        DOMDocument $dom,
        DOMXPath $xpath,
        DOMNode $target,
        string $nama,
        string $nip
    ): void {
        $display = $nama ?: '………………………………..';
        $this->setParagraphText($dom, $xpath, $target, "({$display})", 'center');
        if ($nip !== '') {
            $nipPara = $target->cloneNode(true);
            $this->setParagraphText($dom, $xpath, $nipPara, 'NIP. ' . $nip, 'center');
            $target->parentNode->insertBefore($nipPara, $target->nextSibling);
        }
    }
}
