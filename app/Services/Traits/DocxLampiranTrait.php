<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMXPath;

trait DocxLampiranTrait
{
    private function fillLampiran(DOMXPath $xpath, DOMDocument $dom, array &$media): void
    {
        $body = $xpath->query('/w:document/w:body')->item(0);
        if (!$body) {
            return;
        }
        $paras = iterator_to_array($xpath->query('w:p', $body));
        $byTipe = ['pelapor' => [], 'pemilik' => []];
        foreach ($media as $m) {
            $byTipe[$m['tipe']][] = $m;
        }
        $section = null;
        $relId = 1000;
        $picId = 2000;
        foreach ($paras as $para) {
            $txt = trim($para->textContent);
            $low = mb_strtolower($txt);
            if ($low === 'lampiran pelapor') {
                $section = 'pelapor';
                continue;
            }
            if (mb_strpos($low, 'lampiran administrator') !== false) {
                $section = 'pemilik';
                continue;
            }
            if ($section === null || mb_stripos($txt, 'narasi dan evidence') === false) {
                continue;
            }
            $this->populateLampiranSection($xpath, $dom, $para, $byTipe[$section], $media, $relId, $picId);
            $section = null;
        }
    }

    private function populateLampiranSection(DOMXPath $xpath, DOMDocument $dom, $para, array $items, array &$media, int &$relId, int &$picId): void
    {
        $parent = $para->parentNode;
        if (count($items) === 0) {
            $this->setParaText($xpath, $dom, $para, '< Belum ada lampiran. >');
            return;
        }
        $first = true;
        foreach ($items as $m) {
            $this->renderSingleLampiranItem($xpath, $dom, $parent, $para, $m, $media, $relId, $picId, $first);
        }
        if (!$first) {
            $parent->removeChild($para);
        }
    }

    private function renderSingleLampiranItem(DOMXPath $xpath, DOMDocument $dom, $parent, $para, array $m, array &$media, int &$relId, int &$picId, bool &$first): void
    {
        if ($m['kind'] !== 'image') {
            $line = ($first ? '< ' : '') . $m['label'];
            $first = false;
            $this->setParaText($xpath, $dom, $para, $line);
            return;
        }
        $relId++;
        $picId++;
        $m['relId'] = 'rIdFr016_' . $relId;
        $m['picId'] = $picId;
        $parent->insertBefore($this->buildImagePara($dom, $m), $para);
        $parent->insertBefore($this->buildCaptionPara($dom, $m['label']), $para);
        $this->assignMediaRelId($media, $m['name'], $m['relId']);
        $first = false;
    }

    private function assignMediaRelId(array &$media, string $name, string $relId): void
    {
        foreach ($media as &$mm) {
            if ($mm['name'] === $name) {
                $mm['relId'] = $relId;
            }
        }
        unset($mm);
    }

    private function setParaText(DOMXPath $xpath, DOMDocument $dom, $p, string $text): void
    {
        foreach ($xpath->query('w:r/w:t', $p) as $t) {
            $t->nodeValue = '';
        }
        $runs = $xpath->query('w:r', $p);
        if ($runs->length === 0) {
            return;
        }
        $first = $runs->item(0);
        $t = $xpath->query('w:t', $first)->item(0);
        if (!$t) {
            $t = $dom->createElementNS(self::W, 'w:t');
            $first->appendChild($t);
        }
        $t->nodeValue = $text;
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    }

    private function buildImagePara(DOMDocument $dom, array $m)
    {
        $w = self::W;
        $size = @getimagesize($m['path']);
        $maxW = 14.0;
        if ($size && $size[0] > 0) {
            $ratio = $size[1] / $size[0];
            $widthCm = min($maxW, $size[0] / 96 * 2.54);
            $heightCm = $widthCm * $ratio;
        } else {
            $widthCm = $maxW;
            $heightCm = 7.0;
        }
        $cx = (int) round($widthCm / 2.54 * 914400);
        $cy = (int) round($heightCm / 2.54 * 914400);
        $docId = (int) ($m['picId'] ?? 1);
        $picId = (int) ($m['picId'] ?? 1);
        $name = htmlspecialchars(mb_substr($m['label'], 0, 60), ENT_QUOTES | ENT_XML1, 'UTF-8');

        $p = $dom->createElementNS($w, 'w:p');
        $r = $dom->createElementNS($w, 'w:r');
        $p->appendChild($r);
        $drawing = '<w:drawing xmlns:w="' . $w . '"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<wp:inline distT="0" distB="0" distL="114300" distR="114300">'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:docPr id="' . $docId . '" name="' . $name . '"/>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="' . $picId . '" name="' . $name . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $m['relId'] . '"/><a:srcRect b="0" l="0" r="0" t="0"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>';
        $frag = $dom->createDocumentFragment();
        if (@$frag->appendXML($drawing)) {
            $r->appendChild($frag);
        }

        return $p;
    }

    private function buildCaptionPara(DOMDocument $dom, string $label)
    {
        $w = self::W;
        $p = $dom->createElementNS($w, 'w:p');
        $pPr = $dom->createElementNS($w, 'w:pPr');
        $jc = $dom->createElementNS($w, 'w:jc');
        $jc->setAttribute('w:val', 'center');
        $pPr->appendChild($jc);
        $p->appendChild($pPr);
        $r = $dom->createElementNS($w, 'w:r');
        $p->appendChild($r);
        $rPr = $dom->createElementNS($w, 'w:rPr');
        $sz = $dom->createElementNS($w, 'w:sz');
        $sz->setAttribute('w:val', '18');
        $rPr->appendChild($sz);
        $color = $dom->createElementNS($w, 'w:color');
        $color->setAttribute('w:val', '808080');
        $rPr->appendChild($color);
        $r->appendChild($rPr);
        $t = $dom->createElementNS($w, 'w:t');
        $t->nodeValue = $label;
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $r->appendChild($t);

        return $p;
    }

    private function addImageRel(string $relsXml, array $m): string
    {
        $needle = '</Relationships>';
        $rel = '<Relationship Id="' . $m['relId'] . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $m['name'] . '"/>';
        return mb_strpos($relsXml, $needle) !== false ? str_replace($needle, $rel . $needle, $relsXml) : $relsXml;
    }

    private function ensureImageContentType(?string $typesXml, string $ext): ?string
    {
        if (!$typesXml) {
            return $typesXml;
        }
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'][$ext] ?? null;
        if (!$mime || mb_strpos($typesXml, 'Extension="' . $ext . '"') !== false) {
            return $typesXml;
        }

        return str_replace('</Types>', '<Default Extension="' . $ext . '" ContentType="' . $mime . '"/></Types>', $typesXml);
    }

    private function setCellText(DOMXPath $xpath, DOMDocument $dom, $rowNode, int $cellIndex, string $text): void
    {
        $cells = $xpath->query('w:tc', $rowNode);
        if ($cells->length > $cellIndex) {
            $this->writeCellText($dom, $xpath, $cells->item($cellIndex), $text);
        }
    }

    private function writeCellText(DOMDocument $dom, DOMXPath $xpath, $cellNode, string $text): void
    {
        $paragraphs = $xpath->query('w:p', $cellNode);
        if ($paragraphs->length === 0) {
            return;
        }
        $p = $paragraphs->item(0);
        $rPr = $this->extractRunProperties($xpath, $p);

        foreach (iterator_to_array($xpath->query('w:r', $p)) as $run) {
            $p->removeChild($run);
        }

        $newRun = $dom->createElementNS(self::W, 'w:r');
        if ($rPr) {
            $newRun->appendChild($rPr);
        }

        $newText = $dom->createElementNS(self::W, 'w:t');
        $newText->nodeValue = $text;
        if (trim($text) !== $text) {
            $newText->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        }
        $newRun->appendChild($newText);
        $p->appendChild($newRun);
    }

    private function extractRunProperties(DOMXPath $xpath, $p)
    {
        $existingRPr = $xpath->query('w:r[1]/w:rPr', $p)->item(0) ?? $xpath->query('w:pPr/w:rPr', $p)->item(0);
        return $existingRPr ? $existingRPr->cloneNode(true) : null;
    }
}
