<?php

namespace App\Services\Smki;

use App\Models\SmkiKerentananWeb;
use App\Services\Traits\KerentananWebDocxTablesTrait;
use App\Services\Traits\KerentananWebDocxXmlTrait;
use App\Services\TteResolverService;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class SmkiKerentananWebDocxService
{
    use KerentananWebDocxXmlTrait;
    use KerentananWebDocxTablesTrait;

    public function generateDocx(SmkiKerentananWeb $record): string
    {
        $record->loadMissing('items');
        $tempDir = storage_path('app/temp');
        File::ensureDirectoryExists($tempDir);

        $safeDoc = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
        $outputPath = $tempDir . '/PKW_' . $safeDoc . '_' . uniqid() . '.docx';

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip DOCX.');
        }

        try {
            $extraDocRels = [];
            $logoPath = resource_path('templates/logo-jabar.png');
            $logoMeta = $this->registerPngPart($zip, $logoPath, 'logo_jabar.png', 'rIdLogo');
            if ($logoMeta) {
                $headerRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . $logoMeta['relXml']
                    . '</Relationships>';
                $zip->addFromString('word/_rels/header1.xml.rels', $headerRels);
            }

            $ttePath = app(TteResolverService::class)->imagePath(
                trim((string) $record->nip_penilai),
                trim((string) ($record->nama_penilai ?: ''))
            );
            $tteMeta = $ttePath ? $this->registerPngPart($zip, $ttePath, 'tte_penilai.png', 'rIdTte') : null;
            if ($tteMeta) {
                $extraDocRels[] = $tteMeta['relXml'];
            }

            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml($extraDocRels));
            $zip->addFromString('word/styles.xml', $this->buildStylesXml());
            $zip->addFromString('word/header1.xml', $this->buildHeaderXml($record, $logoMeta['relId'] ?? null));
            $zip->addFromString('word/footer1.xml', $this->buildFooterXml());
            $zip->addFromString('word/document.xml', $this->buildDocumentXml($record, $tteMeta));

            if (!$zip->close()) {
                throw new RuntimeException('Gagal menyimpan paket DOCX.');
            }

            return $outputPath;
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($outputPath);
            throw $e;
        }
    }

    private function buildDocumentXml(SmkiKerentananWeb $record, ?array $tteMeta): string
    {
        $metaTable = $this->buildMetadataTableXml($record);
        $spacer = '<w:p><w:pPr><w:spacing w:before="80" w:after="80"/></w:pPr></w:p>';
        $checklistTable = $this->buildChecklistTableXml($record);

        $sectPr = '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1950" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/>'
            . '</w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<w:body>{$metaTable}{$spacer}{$checklistTable}{$sectPr}</w:body>"
            . '</w:document>';
    }
}
