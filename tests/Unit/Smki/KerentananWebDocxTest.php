<?php

namespace Tests\Unit\Smki;

use App\Models\SmkiKerentananWeb;
use App\Models\SmkiKerentananWebItem;
use App\Services\Smki\SmkiKerentananWebChecklistTemplate;
use App\Services\Smki\SmkiKerentananWebDocxService;
use App\Services\Smki\SmkiKerentananWebService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Collection;
use Tests\TestCase;
use ZipArchive;

class KerentananWebDocxTest extends TestCase
{
    private array $generatedPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->generatedPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_default_checklist_template_contains_40_items_across_9_categories(): void
    {
        $items = SmkiKerentananWebChecklistTemplate::getDefaultItems();

        $this->assertCount(40, $items);
        $categories = array_unique(array_column($items, 'no_kategori'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], array_values($categories));

        $cat9 = array_values(array_filter($items, fn ($i) => $i['no_kategori'] === 9));
        $this->assertCount(2, $cat9);
        $this->assertSame('Kontrol Akses (Autentikasi & Otorisasi)', $cat9[0]['jenis_kerentanan']);
    }

    public function test_calculate_summary_excludes_na_from_compliance_denominator(): void
    {
        $service = new SmkiKerentananWebService();
        $summary = $service->calculateSummary([
            ['status_checkbox' => 'Done'],
            ['status_checkbox' => 'Done'],
            ['status_checkbox' => 'Not Done'],
            ['status_checkbox' => 'N/A'],
        ]);

        $this->assertSame(4, $summary['total_items']);
        $this->assertSame(2, $summary['items_done']);
        $this->assertSame(1, $summary['items_not_done']);
        $this->assertSame(1, $summary['items_na']);
        $this->assertSame(66.67, $summary['compliance_rate']);
    }

    public function test_docx_generation_produces_valid_wordprocessingml_with_checked_statuses(): void
    {
        $defaults = SmkiKerentananWebChecklistTemplate::getDefaultItems();
        $defaults[0]['status_checkbox'] = 'Done';
        $defaults[0]['keterangan'] = 'Menggunakan Eloquent ORM parameterized binding.';
        $defaults[18]['status_checkbox'] = 'N/A';

        $record = new SmkiKerentananWeb([
            'no_dokumen'         => 'PKW-0099',
            'no_revisi'          => '1.0',
            'tanggal_terbit'     => '2026-12-01',
            'nama_instansi'      => 'Diskominfo Provinsi Jawa Barat',
            'nama_aplikasi'      => 'Portal APTIKA <Uji> & Security',
            'pic'                => 'Budi Santoso',
            'jabatan'            => 'Pranata Komputer',
            'tanggal_penilaian'  => '2026-12-01',
            'kota'               => 'Bandung',
            'tanggal_pengesahan' => '2026-12-01',
            'nama_penilai'       => 'Auditor Keamanan',
            'nip_penilai'        => '',
            'total_items'        => 40,
            'items_done'         => 1,
            'items_not_done'     => 38,
            'items_na'           => 1,
            'compliance_rate'    => 2.56,
        ]);

        $models = new Collection(array_map(fn ($row) => new SmkiKerentananWebItem($row), $defaults));
        $record->setRelation('items', $models);

        $path = app(SmkiKerentananWebDocxService::class)->generateDocx($record);
        $this->generatedPaths[] = $path;

        $this->assertFileExists($path);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);

        $docXml = $zip->getFromName('word/document.xml');
        $headerXml = $zip->getFromName('word/header1.xml');
        $zip->close();

        $this->assertIsString($docXml);
        $this->assertIsString($headerXml);

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($docXml));
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        // 3 tables: metadata (1), checklist (2), signature (3)
        $this->assertSame(3, $xp->query('/w:document/w:body/w:tbl')->length);
        // Header + 40 item rows = 41 rows
        $this->assertSame(41, $xp->query('/w:document/w:body/w:tbl[2]/w:tr')->length);
        $this->assertStringContainsString('Portal APTIKA <Uji> & Security', $dom->documentElement->textContent);
        $this->assertStringContainsString('Kontrol Akses (Autentikasi & Otorisasi)', $dom->documentElement->textContent);
        $this->assertStringContainsString('☒ Done', $dom->documentElement->textContent);
        $this->assertStringContainsString('☒ N/A', $dom->documentElement->textContent);
        $this->assertStringContainsString('PKW-0099', $headerXml);
    }
}
