<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMElement;
use DOMXPath;

trait HardeningDocxLayoutTrait
{
    protected function tteImageParagraph(DOMDocument $dom, ?string $align = 'left'): DOMElement
    {
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $p = $dom->createElementNS($ns, 'w:p');
        $pPr = $dom->createElementNS($ns, 'w:pPr');
        if ($align !== null) {
            $jc = $dom->createElementNS($ns, 'w:jc');
            $jc->setAttributeNS($ns, 'w:val', $align);
            $pPr->appendChild($jc);
        }
        $spacing = $dom->createElementNS($ns, 'w:spacing');
        $spacing->setAttributeNS($ns, 'w:before', '40');
        $spacing->setAttributeNS($ns, 'w:after', '40');
        $pPr->appendChild($spacing);
        $p->appendChild($pPr);

        return $p;
    }

    protected function compactTableRows(DOMXPath $xpath, DOMDocument $dom, DOMElement $table, int $fontSize = 19): void
    {
        $this->cleanEmptyCellParagraphs($xpath, $table);
        foreach ($xpath->query('w:tr', $table) as $row) {
            $this->stripRowHeight($xpath, $row);
            $this->applyRowParagraphSpacing($xpath, $dom, $row);
            $this->applyRowFontSizes($xpath, $dom, $row, $fontSize);
        }
    }

    private function cleanEmptyCellParagraphs(DOMXPath $xpath, DOMElement $table): void
    {
        foreach ($xpath->query('.//w:tc', $table) as $cell) {
            $paras = $xpath->query('w:p', $cell);
            for ($pi = $paras->length - 1; $pi >= 1; $pi--) {
                $pNode = $paras->item($pi);
                if (trim($pNode->textContent ?? '') === '') {
                    $pNode->parentNode->removeChild($pNode);
                }
            }
        }
    }

    private function stripRowHeight(DOMXPath $xpath, DOMElement $row): void
    {
        $trPr = $xpath->query('w:trPr', $row)->item(0);
        if (!$trPr) {
            return;
        }
        foreach ($xpath->query('w:trHeight', $trPr) as $th) {
            $th->parentNode->removeChild($th);
        }
    }

    private function applyRowParagraphSpacing(DOMXPath $xpath, DOMDocument $dom, DOMElement $row): void
    {
        foreach ($xpath->query('.//w:p', $row) as $p) {
            $this->setParagraphSpacing($xpath, $dom, $p, 6, 6);
        }
    }

    private function applyRowFontSizes(DOMXPath $xpath, DOMDocument $dom, DOMElement $row, int $fontSize): void
    {
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        foreach ($xpath->query('.//w:r', $row) as $r) {
            $rPr = $xpath->query('w:rPr', $r)->item(0);
            if (!$rPr) {
                $rPr = $dom->createElementNS($ns, 'w:rPr');
                $r->insertBefore($rPr, $r->firstChild);
            }
            foreach (['w:sz', 'w:szCs'] as $tag) {
                $node = $xpath->query($tag, $rPr)->item(0);
                if (!$node) {
                    $node = $dom->createElementNS($ns, $tag);
                    $rPr->appendChild($node);
                }
                $node->setAttribute('w:val', (string) $fontSize);
            }
        }
    }

    protected function setParagraphSpacing(
        DOMXPath $xpath,
        DOMDocument $dom,
        DOMElement $p,
        int $before = 0,
        int $after = 0
    ): void {
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $pPr = $xpath->query('w:pPr', $p)->item(0);
        if (!$pPr) {
            $pPr = $dom->createElementNS($ns, 'w:pPr');
            $p->insertBefore($pPr, $p->firstChild);
        }
        $spacing = $xpath->query('w:spacing', $pPr)->item(0);
        if (!$spacing) {
            $spacing = $dom->createElementNS($ns, 'w:spacing');
            $pPr->appendChild($spacing);
        }
        $spacing->setAttribute('w:before', (string) $before);
        $spacing->setAttribute('w:after', (string) $after);
        $spacing->setAttribute('w:line', '220');
        $spacing->setAttribute('w:lineRule', 'auto');
    }

    protected function buildSignatureTableXml(
        string $kotaTanggal,
        string $auditorName,
        string $auditorNip,
        bool $hasTte
    ): string {
        $nipXml = $auditorNip
            ? '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr><w:br/><w:t>' . htmlspecialchars($auditorNip) . '</w:t></w:r>'
            : '';
        $spaceBr = $hasTte ? '' : '<w:r><w:br/><w:br/><w:br/></w:r>';

        return '
<w:tbl xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:tblPr>
    <w:tblW w:w="9210" w:type="dxa"/>
    <w:tblBorders>
      <w:top w:val="none" w:sz="0" w:space="0" w:color="auto"/>
      <w:left w:val="none" w:sz="0" w:space="0" w:color="auto"/>
      <w:bottom w:val="none" w:sz="0" w:space="0" w:color="auto"/>
      <w:right w:val="none" w:sz="0" w:space="0" w:color="auto"/>
      <w:insideH w:val="none" w:sz="0" w:space="0" w:color="auto"/>
      <w:insideV w:val="none" w:sz="0" w:space="0" w:color="auto"/>
    </w:tblBorders>
    <w:tblLayout w:type="fixed"/>
  </w:tblPr>
  <w:tr>
    <w:tc>
      <w:tcPr><w:tcW w:w="4800" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>
      <w:p>
        <w:pPr><w:spacing w:before="60" w:after="20"/><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr></w:pPr>
        <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr><w:t>Checklist hardening</w:t></w:r>
      </w:p>
      <w:p>
        <w:pPr><w:spacing w:before="0" w:after="0"/><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:sz w:val="17"/><w:szCs w:val="17"/></w:rPr></w:pPr>
        <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:sz w:val="17"/><w:szCs w:val="17"/></w:rPr><w:t>*Coret salah satu</w:t></w:r>
      </w:p>
    </w:tc>
    <w:tc>
      <w:tcPr><w:tcW w:w="4410" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>
      <w:p>
        <w:pPr><w:jc w:val="left"/><w:spacing w:before="40" w:after="10"/><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr></w:pPr>
        <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr><w:t>' . htmlspecialchars($kotaTanggal) . '</w:t></w:r>
      </w:p>
      <w:p>
        <w:pPr><w:jc w:val="left"/><w:spacing w:before="0" w:after="0"/><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr></w:pPr>
        <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr><w:t>Specimen pembuat,</w:t></w:r>' . $spaceBr . '
      </w:p>
      <w:p>
        <w:pPr><w:jc w:val="left"/><w:spacing w:before="0" w:after="0"/></w:pPr>
        <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>( ' . htmlspecialchars($auditorName) . ' )</w:t></w:r>' . $nipXml . '
      </w:p>
    </w:tc>
  </w:tr>
</w:tbl>';
    }

    protected function getCleanFooterXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:p>
    <w:pPr><w:pBdr><w:top w:val="single" w:sz="4" w:space="1" w:color="000000"/></w:pBdr><w:jc w:val="left"/></w:pPr>
    <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:i/><w:iCs/><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr><w:t xml:space="preserve">Klasifikasi: </w:t></w:r>
    <w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:b/><w:bCs/><w:i/><w:iCs/><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr><w:t>INTERNAL</w:t></w:r>
  </w:p>
</w:ftr>';
    }
}
