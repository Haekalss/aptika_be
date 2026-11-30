<?php

namespace App\Services\Concerns;

use DOMDocument;
use DOMNode;
use DOMXPath;
use Exception;

/**
 * Helper pengisian template .docx (WordprocessingML) lewat DOM, dipakai
 * service ekspor SMKI (FR-038, FR-039, FR-040, FR-045). Format run (font,
 * ukuran) selalu mengikuti template asli.
 */
trait FillsDocxTemplate
{
    use FillsDocxTableCells;

    private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const XML_NS = 'http://www.w3.org/XML/1998/namespace';

    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Cari file template .docx yang tersedia dari daftar kandidat path.
     */
    protected static function resolveDocxTemplateStatic(array $candidates, string $docCode = 'SMKI'): string
    {
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        throw new Exception("Template dokumen {$docCode} tidak ditemukan di server.");
    }

    protected function resolveDocxTemplate(array $candidates, string $docCode = 'SMKI'): string
    {
        return self::resolveDocxTemplateStatic($candidates, $docCode);
    }

    private function docxXPath(DOMDocument $dom): DOMXPath
    {
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::W_NS);

        return $xp;
    }

    private function tanggalIndo($date): string
    {
        $str = trim((string) $date);
        $ts = $str !== '' ? strtotime($str) : false;
        if (!$ts) {
            return $str;
        }

        return (int) date('j', $ts) . ' ' . self::BULAN[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }

    /** Tanggal ringkas gaya kop dokumen, mis. 07-Jul-2022. */
    private function tanggalRingkas($date): string
    {
        $str = trim((string) $date);
        $ts = $str !== '' ? strtotime($str) : false;
        if (!$ts) {
            return $str;
        }
        $short = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return date('d', $ts) . '-' . $short[(int) date('n', $ts) - 1] . '-' . date('Y', $ts);
    }

    private function loadPart(\ZipArchive $zip, string $name): ?DOMDocument
    {
        $xml = $zip->getFromName($name);
        if ($xml === false) {
            return null;
        }
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        @$dom->loadXML($xml);

        return $dom;
    }

    private array $docxRelsCache = [];

    private function docxRels(\ZipArchive $zip): ?string
    {
        $key = spl_object_id($zip);
        if (!array_key_exists($key, $this->docxRelsCache)) {
            $xml = $zip->getFromName('word/_rels/document.xml.rels');
            $this->docxRelsCache[$key] = $xml === false ? null : $xml;
        }

        return $this->docxRelsCache[$key];
    }

    private function putDocxRels(\ZipArchive $zip, string $xml): void
    {
        $this->docxRelsCache[spl_object_id($zip)] = $xml;
        $zip->addFromString('word/_rels/document.xml.rels', $xml);
    }

    /**
     * Sisipkan gambar (PNG) ke dalam paragraf .docx.
     */
    private function insertImageIntoParagraph(
        \ZipArchive $zip,
        DOMDocument $dom,
        DOMXPath $xp,
        DOMNode $paragraph,
        string $imagePath,
        int $widthPx = 300
    ): bool {
        $binary = is_file($imagePath) ? (string) @file_get_contents($imagePath) : '';
        $size = $binary !== '' ? @getimagesize($imagePath) : false;
        $relsXml = ($size && $size[0] > 0) ? (string) $this->docxRels($zip) : '';
        if (!str_contains($relsXml, '</Relationships>')) {
            return false;
        }

        static $seq = 0;
        $seq++;
        $mediaName = 'tte_' . substr(sha1($binary), 0, 10) . '_' . $seq . '.png';
        $zip->addFromString('word/media/' . $mediaName, $binary);

        $relId = $this->registerDocxImageRel($zip, $relsXml, $mediaName);
        $cx = (int) round($widthPx * 9525);
        $cy = (int) round(($widthPx * $size[1] / $size[0]) * 9525);

        return $this->appendDrawingRunNode($dom, $paragraph, $relId, $seq, $cx, $cy);
    }

    private function registerDocxImageRel(\ZipArchive $zip, string $relsXml, string $mediaName): string
    {
        preg_match_all('/Id="rIdTte(\d+)"/', $relsXml, $m);
        $nextNum = empty($m[1]) ? 1 : (max(array_map('intval', $m[1])) + 1);
        $relId = 'rIdTte' . $nextNum;

        $relXml = '<Relationship Id="' . $relId . '"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image"'
            . ' Target="media/' . $mediaName . '"/>';

        $this->putDocxRels($zip, str_replace('</Relationships>', $relXml . '</Relationships>', $relsXml));

        return $relId;
    }

    private function appendDrawingRunNode(
        DOMDocument $dom,
        DOMNode $paragraph,
        string $relId,
        int $seq,
        int $cx,
        int $cy
    ): bool {
        $tmp = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<root xmlns:w="' . self::W_NS . '"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="' . (1000 + $seq) . '" name="TTE ' . $seq . '"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="' . (2000 + $seq) . '" name="tte.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $relId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic>'
            . '</wp:inline></w:drawing></w:r></root>';

        @$tmp->loadXML($wrapped);
        $runNode = $tmp->documentElement?->firstChild;
        if (!$runNode) {
            return false;
        }
        $paragraph->appendChild($dom->importNode($runNode, true));

        return true;
    }
}
