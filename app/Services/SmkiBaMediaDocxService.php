<?php

namespace App\Services;

use App\Models\BeritaAcara;
use App\Services\Traits\BaMediaDocxXmlTemplatesTrait;
use Exception;
use ZipArchive;

class SmkiBaMediaDocxService
{
    use BaMediaDocxXmlTemplatesTrait;

    protected static array $hariIndo = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
    ];

    protected static array $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function formatTanggalKalimat(string $dateStr): string
    {
        $timestamp = strtotime($dateStr) ?: time();
        $englishDay = date('l', $timestamp);
        $hari = self::$hariIndo[$englishDay] ?? $englishDay;
        $tanggal = date('j', $timestamp);
        $bulanNum = (int) date('n', $timestamp);
        $bulan = self::$bulanIndo[$bulanNum] ?? date('F', $timestamp);
        $tahun = date('Y', $timestamp);

        return "Pada hari ini {$hari}, tanggal {$tanggal}, bulan {$bulan}, tahun {$tahun} telah dilakukan kegiatan Penghancuran/Disposal terhadap media sebagai berikut:";
    }

    public static function formatTanggalIndo(string $dateStr): string
    {
        $timestamp = strtotime($dateStr) ?: time();
        $tanggal = date('j', $timestamp);
        $bulanNum = (int) date('n', $timestamp);
        $bulan = self::$bulanIndo[$bulanNum] ?? date('F', $timestamp);
        $tahun = date('Y', $timestamp);

        return "{$tanggal} {$bulan} {$tahun}";
    }

    public function generateDocx(BeritaAcara $ba, array $options = []): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $outputPath = $tempDir . '/FR014_BA_Media_' . ($ba->id_ba ?? uniqid()) . '_' . time() . '.docx';

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Gagal membuat file arsip DOCX sementara.');
        }

        $zip->addFromString('[Content_Types].xml', $this->getContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->getRootRelsXml());

        $hasLogo = false;
        $logoPath = resource_path('templates/logo-jabar.png');
        if (!file_exists($logoPath)) {
            $logoPath = base_path('public/logo-jabar.png');
        }
        if (file_exists($logoPath)) {
            $hasLogo = true;
            $zip->addFile($logoPath, 'word/media/image1.png');
        }

        $tteImages = $this->resolveTteImages($ba);
        foreach ($tteImages as $mediaName => $binary) {
            $zip->addFromString('word/media/' . $mediaName, $binary);
        }
        $zip->addFromString('word/_rels/document.xml.rels', $this->getDocumentRelsXml($hasLogo, array_keys($tteImages)));
        $zip->addFromString('word/styles.xml', $this->getStylesXml());
        $zip->addFromString('word/document.xml', $this->buildDocumentXml($ba, $options, $hasLogo, $tteImages));

        $zip->close();
        return $outputPath;
    }

    protected function resolveTteImages(BeritaAcara $ba): array
    {
        $out = [];
        $pairs = [
            'tte_pelaksana.png' => [(string) ($ba->nip_pelaksana ?? ''), (string) $ba->nama_pelaksana_display],
            'tte_diketahui.png' => [(string) ($ba->nip_diketahui ?? ''), (string) $ba->nama_diketahui_display],
        ];
        foreach ($pairs as $mediaName => [$nip, $nama]) {
            $binary = $this->loadSignerImageBinary($nip, $nama);
            if ($binary !== null) {
                $out[$mediaName] = $binary;
            }
        }
        return $out;
    }

    private function loadSignerImageBinary(string $nip, string $nama): ?string
    {
        try {
            $path = app(\App\Services\TteResolverService::class)->imagePath($nip, $nama);
        } catch (\Throwable) {
            return null;
        }
        if (!$path || !is_file($path)) {
            return null;
        }
        $binary = @file_get_contents($path);
        return ($binary !== false && $binary !== '') ? $binary : null;
    }

    protected function tteOrNameBlock(array $tteImages, string $mediaName, string $nama, string $nip): string
    {
        if (isset($tteImages[$mediaName])) {
            return $this->tteDrawingXml($tteImages, $mediaName);
        }

        $out = '<w:p><w:pPr><w:spacing w:before="900" w:after="0"/></w:pPr></w:p>';
        $out .= '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:u w:val="single"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>'
            . htmlspecialchars($nama, ENT_XML1, 'UTF-8') . '</w:t></w:r></w:p>';
        if ($nip !== '') {
            $out .= '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr>'
                . '<w:r><w:rPr><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>NIP. '
                . htmlspecialchars($nip, ENT_XML1, 'UTF-8') . '</w:t></w:r></w:p>';
        }
        return $out;
    }

    protected function tteDrawingXml(array $tteImages, string $mediaName): string
    {
        if (!isset($tteImages[$mediaName])) {
            return '<w:p><w:pPr><w:spacing w:before="900" w:after="0"/></w:pPr></w:p>';
        }

        $relId = 'rIdTte' . (3 + array_search($mediaName, array_keys($tteImages), true));
        $uid = 10 + (int) array_search($mediaName, array_keys($tteImages), true);
        $size = @getimagesizefromstring($tteImages[$mediaName]);
        $wPx = 270;
        $hPx = ($size && $size[0] > 0) ? (int) round($wPx * $size[1] / $size[0]) : 70;
        $cx = $wPx * 9525;
        $cy = max(1, $hPx) * 9525;

        return '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="60"/></w:pPr><w:r><w:drawing>'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="' . $uid . '" name="' . htmlspecialchars($mediaName, ENT_XML1, 'UTF-8') . '"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="' . (100 + $uid) . '" name="tte.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $relId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic>'
            . '</wp:inline></w:drawing></w:r></w:p>';
    }

    protected function buildDocumentXml(BeritaAcara $ba, array $options, bool $hasLogo, array $tteImages = []): string
    {
        $noDokumen = $options['no_dokumen'] ?? ($ba->nomor_dokumen ?: 'FR014-SMKI');
        $noRevisi = $options['no_revisi'] ?? '1.0';
        $tanggalBerlaku = $options['tanggal_berlaku'] ?? ($ba->tanggal_pelaksanaan ? self::formatTanggalIndo((string) $ba->tanggal_pelaksanaan) : '15 September 2025');

        $kalimatPembuka = self::formatTanggalKalimat((string) ($ba->tanggal_pelaksanaan ?: date('Y-m-d')));
        $alasanText = $ba->alasan_penghancuran ?: 'Media/perangkat tersebut dilakukan penghancuran atau disposal karena mengalami kerusakan, sudah tidak digunakan, dan sebagian data di dalamnya sudah tidak diperlukan. Kegiatan penghancuran dilakukan untuk mencegah penggunaan kembali perangkat serta mengurangi risiko akses terhadap informasi yang tersimpan pada media.';

        $namaPelaksana = $ba->nama_pelaksana_display;
        $nipPelaksana = trim((string) ($ba->nip_pelaksana ?? ''));
        $namaDiketahui = $ba->nama_diketahui_display;
        $nipDiketahui = trim((string) ($ba->nip_diketahui ?? ''));

        $headerTable = $this->buildHeaderTableXml($this->getLogoDrawingXml($hasLogo), $noDokumen, $noRevisi, $tanggalBerlaku);
        $mediaRowsXml = $this->buildMediaRowsXml($ba->detailMedia ?? collect());

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
            xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
            xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"
            xmlns:v="urn:schemas-microsoft-com:vml"
            xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
            xmlns:w10="urn:schemas-microsoft-com:office:word"
            xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
            xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
  <w:body>
    ' . $headerTable . '
    <w:p><w:pPr><w:spacing w:before="240" w:after="160"/></w:pPr></w:p>
    <w:p>
      <w:pPr><w:spacing w:line="320" w:lineRule="auto" w:after="200"/><w:jc w:val="both"/></w:pPr>
      <w:r><w:rPr><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>' . htmlspecialchars($kalimatPembuka, ENT_XML1, 'UTF-8') . '</w:t></w:r>
    </w:p>
    <w:tbl>
      <w:tblPr>
        <w:tblW w:w="9800" w:type="dxa"/>
        <w:tblBorders>
          <w:top w:val="single" w:sz="6" w:space="0" w:color="000000"/>
          <w:left w:val="single" w:sz="6" w:space="0" w:color="000000"/>
          <w:bottom w:val="single" w:sz="6" w:space="0" w:color="000000"/>
          <w:right w:val="single" w:sz="6" w:space="0" w:color="000000"/>
          <w:insideH w:val="single" w:sz="4" w:space="0" w:color="000000"/>
          <w:insideV w:val="single" w:sz="4" w:space="0" w:color="000000"/>
        </w:tblBorders>
        <w:tblCellMar>
          <w:top w:w="120" w:type="dxa"/><w:left w:w="140" w:type="dxa"/>
          <w:bottom w:w="120" w:type="dxa"/><w:right w:w="140" w:type="dxa"/>
        </w:tblCellMar>
      </w:tblPr>
      <w:tr>
        <w:trPr><w:tblHeader/></w:trPr>
        <w:tc><w:tcPr><w:tcW w:w="600" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>No</w:t></w:r></w:p></w:tc>
        <w:tc><w:tcPr><w:tcW w:w="2600" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Nama Perangkat</w:t></w:r></w:p></w:tc>
        <w:tc><w:tcPr><w:tcW w:w="3200" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Spesifikasi/ Serial No.</w:t></w:r></w:p></w:tc>
        <w:tc><w:tcPr><w:tcW w:w="1200" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Jumlah</w:t></w:r></w:p></w:tc>
        <w:tc><w:tcPr><w:tcW w:w="2200" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Keterangan</w:t></w:r></w:p></w:tc>
      </w:tr>
      ' . $mediaRowsXml . '
    </w:tbl>
    <w:p><w:pPr><w:spacing w:before="240" w:after="80"/></w:pPr></w:p>
    <w:p><w:pPr><w:spacing w:after="80"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>Alasan Penghancuran :</w:t></w:r></w:p>
    <w:p>
      <w:pPr><w:spacing w:line="320" w:lineRule="auto" w:after="360"/><w:jc w:val="both"/></w:pPr>
      <w:r><w:rPr><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>' . htmlspecialchars($alasanText, ENT_XML1, 'UTF-8') . '</w:t></w:r>
    </w:p>
    <w:tbl>
      <w:tblPr>
        <w:tblW w:w="9800" w:type="dxa"/>
        <w:tblBorders>
          <w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/>
          <w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/>
        </w:tblBorders>
      </w:tblPr>
      <w:tr>
        <w:tc>
          <w:tcPr><w:tcW w:w="4900" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>
          <w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>Pelaksana,</w:t></w:r></w:p>'
          . $this->tteOrNameBlock($tteImages, 'tte_pelaksana.png', $namaPelaksana, $nipPelaksana) . '
          <w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Unit Pelaksana Teknis</w:t></w:r></w:p>
        </w:tc>
        <w:tc>
          <w:tcPr><w:tcW w:w="4900" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>
          <w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr><w:t>Yang Mengetahui,</w:t></w:r></w:p>'
          . $this->tteOrNameBlock($tteImages, 'tte_diketahui.png', $namaDiketahui, $nipDiketahui) . '
          <w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>Pengawas / Penanggung Jawab</w:t></w:r></w:p>
        </w:tc>
      </w:tr>
    </w:tbl>
    <w:sectPr>
      <w:pgSz w:w="11906" w:h="16838"/>
      <w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/>
    </w:sectPr>
  </w:body>
</w:document>';
    }
}
