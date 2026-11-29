<?php

namespace App\Services\Smki;

use App\Models\Bidang;
use App\Models\SmkiDetailTemuan;
use App\Models\SmkiKategoriTemuan;
use App\Models\SmkiLaporanAudit;
use App\Models\SmkiUnitKerja;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SmkiLaporanAuditService
{
    public function getFilteredList(Request $request): array
    {
        $query = SmkiLaporanAudit::with(['unitKerja', 'kategoriTemuan', 'detailTemuans'])
            ->orderBy('id_laporan_audit', 'desc');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nomor_laporan', 'like', "%{$search}%")
                    ->orWhere('nama_unit_kerja', 'like', "%{$search}%")
                    ->orWhere('auditor', 'like', "%{$search}%")
                    ->orWhere('auditee', 'like', "%{$search}%")
                    ->orWhere('kategori', 'like', "%{$search}%")
                    ->orWhere('klausul_annex', 'like', "%{$search}%");
            });
        }

        $uk = trim((string) $request->input('unit_kerja', ''));
        if ($uk !== '' && $uk !== 'Semua Unit') {
            $query->where(function ($q) use ($uk) {
                $q->where('nama_unit_kerja', 'like', "%{$uk}%")->orWhere('id_unit_kerja', $uk);
            });
        }

        $status = trim((string) $request->input('status', ''));
        if ($status !== '' && $status !== 'Semua') {
            $query->where('status', $status);
        }

        if ($request->filled('date_from')) {
            $query->where('tanggal_audit', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('tanggal_audit', '<=', $request->input('date_to'));
        }

        $baseQuery = SmkiLaporanAudit::query();
        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        return [
            'data' => $items,
            'stats' => [
                'total_laporan'   => (clone $baseQuery)->count(),
                'sedang_ditinjau' => (clone $baseQuery)->where('status', 'Sedang Ditinjau')->count(),
                'total_draft'     => (clone $baseQuery)->where('status', 'Draft')->count(),
                'total_selesai'   => (clone $baseQuery)->where('status', 'Selesai')->count(),
            ],
            'meta' => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ] : [
                'current_page' => 1,
                'last_page'    => 1,
                'per_page'     => count($items),
                'total'        => count($items),
            ],
        ];
    }

    public function getLookupData(): array
    {
        $unitKerjas = SmkiUnitKerja::orderBy('nama_unit_kerja', 'asc')->get();
        if ($unitKerjas->isEmpty()) {
            $unitKerjas = Bidang::select('id as id_unit_kerja', 'name as nama_unit_kerja')->get();
        }

        $latest = SmkiLaporanAudit::orderBy('id_laporan_audit', 'desc')->first();
        $nextId = $latest ? ($latest->id_laporan_audit + 1) : 1;

        return [
            'unit_kerjas'      => $unitKerjas,
            'kategori_temuans' => SmkiKategoriTemuan::orderBy('nama_kategori', 'asc')->get(),
            'suggested_nomor'  => 'FR-006-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT),
            'standard_clauses' => $this->standardClauses(),
            'statuses' => ['Draft', 'Sedang Ditinjau', 'Selesai'],
        ];
    }

    private function standardClauses(): array
    {
        return [
            'A.5.1 Policies for Information Security',
            'A.5.9 Inventory of Information and Other Associated Assets',
            'A.5.15 Access Control',
            'A.5.18 Access Rights',
            'A.6.8 Information Security Event Reporting',
            'A.7.4 Physical Security Monitoring',
            'A.8.10 Information Deletion',
            'A.8.12 Data Leakage Prevention',
            'A.8.20 Network Security',
            'A.8.24 Use of Cryptography',
            'A.8.28 Secure Coding',
            'A.12.1 Operational Procedures',
            'Multi-Clause (Lihat Rincian)',
        ];
    }

    public function createReport(Request $request): SmkiLaporanAudit
    {
        return DB::transaction(function () use ($request) {
            $nomorLaporan = $this->resolveNomorLaporan($request->input('nomor_laporan'));
            $unitKerjaName = trim($request->input('unit_kerja'));
            $ukRecord = SmkiUnitKerja::where('nama_unit_kerja', $unitKerjaName)->first();
            $details = $request->input('details', []);
            $counts = $this->resolveFindingCounts($request, $details);

            $report = SmkiLaporanAudit::create([
                'nomor_laporan'   => $nomorLaporan,
                'temuan_major'    => $counts['major'],
                'temuan_minor'    => $counts['minor'],
                'ofi'             => $counts['ofi'],
                'id_unit_kerja'   => $ukRecord?->id_unit_kerja,
                'nama_unit_kerja' => $unitKerjaName,
                'auditor'         => $request->input('auditor'),
                'auditee'         => $request->input('auditee'),
                'tanggal_audit'   => $request->input('tanggal_audit') ?: Carbon::now()->toDateString(),
                'id_kategori'     => $request->input('id_kategori'),
                'kategori'        => $request->input('kategori', 'Kategori'),
                'klausul_annex'   => $request->input('klausul_annex', 'Multi-Clause (Lihat Rincian)'),
                'latar_belakang'  => $request->input('latar_belakang', 'Audit internal merupakan salah satu persyaratan ISO/IEC 27001:2022 yang harus dipenuhi oleh Dinas Komunikasi dan Informatika Provinsi Jawa Barat sebagai bentuk dari evaluasi kinerja sistem manajemen. Audit internal dimaksudkan untuk meninjau tingkat kesesuaian dan efektivitas penerapan Sistem Manajemen Keamanan Informasi (SMKI) yang telah diimplementasikan.'),
                'tujuan'          => $request->input('tujuan', "1. Memeriksa kesesuaian atau ketidaksesuaian persyaratan standar.\n2. Memeriksa kesesuaian pencapaian tujuan keamanan informasi yang telah ditentukan.\n3. Menemukan peluang perbaikan dari proses implementasi SMKI sehingga tercapai perbaikan berkelanjutan."),
                'ruang_lingkup'   => $request->input('ruang_lingkup', "Pelaksanaan audit internal SMKI Dinas Komunikasi dan Informatika Provinsi Jawa Barat dilakukan oleh Tim Audit Internal. Ruang lingkup audit mencakup ke beberapa unit kerja terkait, diantaranya : {$unitKerjaName}"),
                'status'          => $request->input('status', 'Draft'),
                'bidang_id'       => $request->user()?->bidang_id,
                'user_id'         => $request->user()?->id,
            ]);

            $this->syncDetails($report, $details);
            return $report->load('detailTemuans');
        });
    }

    public function updateReport(Request $request, SmkiLaporanAudit $report): SmkiLaporanAudit
    {
        return DB::transaction(function () use ($request, $report) {
            $unitKerjaName = trim($request->input('unit_kerja'));
            $ukRecord = SmkiUnitKerja::where('nama_unit_kerja', $unitKerjaName)->first();
            $details = $request->input('details', []);
            $counts = $this->resolveFindingCounts($request, $details);

            $report->update([
                'nomor_laporan'   => $request->input('nomor_laporan', $report->nomor_laporan),
                'temuan_major'    => $counts['major'],
                'temuan_minor'    => $counts['minor'],
                'ofi'             => $counts['ofi'],
                'id_unit_kerja'   => $ukRecord?->id_unit_kerja,
                'nama_unit_kerja' => $unitKerjaName,
                'auditor'         => $request->input('auditor'),
                'auditee'         => $request->input('auditee'),
                'tanggal_audit'   => $request->input('tanggal_audit', $report->tanggal_audit),
                'id_kategori'     => $request->input('id_kategori', $report->id_kategori),
                'kategori'        => $request->input('kategori', $report->kategori),
                'klausul_annex'   => $request->input('klausul_annex', $report->klausul_annex),
                'latar_belakang'  => $request->input('latar_belakang', $report->latar_belakang),
                'tujuan'          => $request->input('tujuan', $report->tujuan),
                'ruang_lingkup'   => $request->input('ruang_lingkup', $report->ruang_lingkup),
                'status'          => $request->input('status', $report->status),
            ]);

            SmkiDetailTemuan::where('id_laporan_audit', $report->id_laporan_audit)->delete();
            $this->syncDetails($report, $details);

            return $report->load('detailTemuans');
        });
    }

    private function resolveNomorLaporan(?string $nomorLaporan): string
    {
        if (!empty($nomorLaporan)) {
            return $nomorLaporan;
        }
        $latest = SmkiLaporanAudit::orderBy('id_laporan_audit', 'desc')->first();
        $nextId = $latest ? ($latest->id_laporan_audit + 1) : 1;
        return 'FR-006-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);
    }

    private function resolveFindingCounts(Request $request, array $details): array
    {
        $counts = ['major' => 0, 'minor' => 0, 'ofi' => 0];
        foreach ($details as $d) {
            $this->incrementCategoryCount($counts, strtolower(trim($d['kategori_temuan'] ?? '')));
        }

        return [
            'major' => $this->overrideCount($request, 'temuan_major', $counts['major']),
            'minor' => $this->overrideCount($request, 'temuan_minor', $counts['minor']),
            'ofi'   => $this->overrideCount($request, 'ofi', $counts['ofi']),
        ];
    }

    private function incrementCategoryCount(array &$counts, string $kat): void
    {
        if (str_contains($kat, 'major')) {
            $counts['major']++;
        } elseif (str_contains($kat, 'minor')) {
            $counts['minor']++;
        } elseif (str_contains($kat, 'ofi')) {
            $counts['ofi']++;
        }
    }

    private function overrideCount(Request $request, string $field, int $fallback): int
    {
        $val = $request->input($field);
        return ($request->has($field) && $val !== '' && $val !== null) ? (int) $val : $fallback;
    }

    private function syncDetails(SmkiLaporanAudit $report, array $details): void
    {
        foreach ($details as $d) {
            $this->storeSingleDetail($report, $d);
        }
    }

    private function storeSingleDetail(SmkiLaporanAudit $report, array $d): void
    {
        if (empty($d['deskripsi_temuan']) && empty($d['klausul_annex'])) {
            return;
        }
        SmkiDetailTemuan::create([
            'id_laporan_audit' => $report->id_laporan_audit,
            'tanggal_audit'    => !empty($d['tanggal_audit']) ? $d['tanggal_audit'] : $report->tanggal_audit,
            'id_kategori'      => $d['id_kategori'] ?? null,
            'kategori_temuan'  => $d['kategori_temuan'] ?? 'Major',
            'klausul_annex'    => $d['klausul_annex'] ?? '',
            'deskripsi_temuan' => $d['deskripsi_temuan'] ?? '',
            'rekomendasi'      => $d['rekomendasi'] ?? '',
        ]);
    }
}
