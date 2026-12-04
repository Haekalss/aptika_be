<?php

namespace App\Services\Smki;

use App\Models\DetailScreening;
use App\Models\ItemScreening;
use App\Models\Jabatan;
use App\Models\MasterBidang;
use App\Models\ScreeningKaryawan;
use App\Services\TteResolverService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SmkiScreeningKaryawanService
{
    public function getFilteredList(Request $request): array
    {
        $query = ScreeningKaryawan::with(['jabatan', 'bidang', 'details.item'])
            ->orderBy('tanggal_screening', 'desc')
            ->orderBy('id_screening', 'desc');

        if ($request->filled('search')) {
            $this->applySearchFilters($query, trim((string) $request->input('search')));
        }
        if ($request->filled('tahun') && $request->input('tahun') !== 'ALL') {
            $query->where('tahun', $request->input('tahun'));
        }
        if ($request->filled('id_bidang') && $request->input('id_bidang') !== 'ALL') {
            $query->where('id_bidang', $request->input('id_bidang'));
        }
        if ($request->filled('kesimpulan') && $request->input('kesimpulan') !== 'ALL') {
            $query->where('kesimpulan', $request->input('kesimpulan'));
        }

        $perPage = (int) $request->input('per_page', 5);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        $stats = ScreeningKaryawan::query()->selectRaw(
            "COUNT(*) AS total_screening,
             COUNT(DISTINCT nama_karyawan) AS total_karyawan,
             MAX(tahun) AS tahun_periode,
             COALESCE(SUM(CASE WHEN kesimpulan = ? THEN 1 ELSE 0 END), 0) AS status_lengkap,
             COALESCE(SUM(CASE WHEN kesimpulan = ? THEN 1 ELSE 0 END), 0) AS status_perlu",
            ['Administrasi Lengkap', 'Perlu melengkapi administrasi']
        )->first();

        return [
            'data' => $items,
            'stats' => [
                'total_screening'         => (int) ($stats->total_screening ?? 0),
                'total_karyawan'          => (int) ($stats->total_karyawan ?? 0),
                'tahun_periode'           => $stats->tahun_periode ?? 2026,
                'status_lengkap'          => (int) ($stats->status_lengkap ?? 0),
                'status_perlu_melengkapi' => (int) ($stats->status_perlu ?? 0),
            ],
            'metadata' => [
                'no_dokumen'      => 'FR-012/KOM.03.05/SANDIKAMI/',
                'no_revisi'       => '1.1',
                'tanggal_berlaku' => '20 Januari 2022',
                'judul_formulir'  => 'Berita Acara Screening Karyawan Outsourcing',
            ],
            'meta' => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
                'from'         => $paginated->firstItem() ?? 0,
                'to'           => $paginated->lastItem() ?? 0,
            ] : [
                'total' => count($items),
                'from'  => count($items) > 0 ? 1 : 0,
                'to'    => count($items),
            ],
        ];
    }

    public function getLookupData(): array
    {
        $tahunOptions = ScreeningKaryawan::select('tahun')->distinct()->orderBy('tahun', 'desc')->pluck('tahun')->toArray();
        if (!in_array(2026, $tahunOptions)) {
            array_unshift($tahunOptions, 2026);
        }

        return [
            'jabatan'            => Jabatan::orderBy('nama_jabatan', 'asc')->get(),
            'bidang'             => MasterBidang::orderBy('id_bidang', 'asc')->get(),
            'items'              => ItemScreening::orderBy('id_item', 'asc')->get(),
            'tahun_options'      => $tahunOptions,
            'kesimpulan_options' => ['Perlu melengkapi administrasi', 'Administrasi Lengkap'],
        ];
    }

    public function createScreening(Request $request): ScreeningKaryawan
    {
        return DB::transaction(function () use ($request) {
            $screening = ScreeningKaryawan::create($this->extractScreeningFields($request));
            $firstDetailId = $this->createDetails($screening, $request->input('details', []));

            if ($firstDetailId) {
                $screening->id_detail = $firstDetailId;
                $screening->save();
            }

            return ScreeningKaryawan::with(['jabatan', 'bidang', 'details.item'])->find($screening->id_screening);
        });
    }

    public function updateScreening(Request $request, ScreeningKaryawan $screening): ScreeningKaryawan
    {
        return DB::transaction(function () use ($request, $screening) {
            $screening->update($this->extractScreeningFields($request));
            if ($request->has('details')) {
                $this->syncUpdatedDetails($screening, $request->input('details', []));
            }

            return ScreeningKaryawan::with(['jabatan', 'bidang', 'details.item'])->find($screening->id_screening);
        });
    }

    public function resolveTteDataUri(ScreeningKaryawan $screening): ?string
    {
        try {
            $path = app(TteResolverService::class)->imagePath(
                (string) ($screening->nip_verifikator ?? ''),
                (string) ($screening->nama_verifikator ?? '')
            );
            return $this->fileToDataUri($path);
        } catch (\Throwable) {
            return null;
        }
    }

    private function fileToDataUri(?string $path): ?string
    {
        if (!$path || !is_file($path)) {
            return null;
        }
        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    private function extractScreeningFields(Request $request): array
    {
        return [
            'nama_karyawan'     => trim($request->input('nama_karyawan')),
            'id_jabatan'        => $request->input('id_jabatan'),
            'id_bidang'         => $request->input('id_bidang'),
            'tahun'             => $request->input('tahun'),
            'tanggal_screening' => $request->input('tanggal_screening'),
            'kesimpulan'        => $request->input('kesimpulan'),
            'catatan'           => $request->input('catatan'),
            'nama_verifikator'  => $request->input('nama_verifikator'),
            'nip_verifikator'   => $request->input('nip_verifikator'),
            'ditandatangani_di' => $request->input('ditandatangani_di'),
            'tanggal_ttd'       => $request->input('tanggal_ttd'),
        ];
    }

    private function createDetails(ScreeningKaryawan $screening, array $details): ?int
    {
        $firstDetailId = null;
        foreach ($details as $item) {
            $detail = DetailScreening::create([
                'id_screening' => $screening->id_screening,
                'id_item'      => $item['id_item'],
                'status'       => $item['status'],
                'keterangan'   => $item['keterangan'] ?? null,
                'kesimpulan'   => $screening->kesimpulan,
                'catatan'      => $screening->catatan,
            ]);
            $firstDetailId ??= $detail->id_detail;
        }
        return $firstDetailId;
    }

    private function syncUpdatedDetails(ScreeningKaryawan $screening, array $details): void
    {
        foreach ($details as $item) {
            DetailScreening::updateOrCreate(
                ['id_screening' => $screening->id_screening, 'id_item' => $item['id_item']],
                [
                    'status'     => $item['status'],
                    'keterangan' => $item['keterangan'] ?? null,
                    'kesimpulan' => $screening->kesimpulan,
                    'catatan'    => $screening->catatan,
                ]
            );
        }
    }

    private function applySearchFilters(Builder $query, string $search): void
    {
        $like = "%{$search}%";
        $jabatanIds = Jabatan::query()->select('id_jabatan')->where('nama_jabatan', 'like', $like);
        $bidangIds = MasterBidang::query()->select('id_bidang')->where('nama_bidang', 'like', $like);

        $query->where(function (Builder $q) use ($like, $jabatanIds, $bidangIds) {
            $q->where('nama_karyawan', 'like', $like)
                ->orWhere('tahun', 'like', $like)
                ->orWhere('catatan', 'like', $like)
                ->orWhere('kesimpulan', 'like', $like)
                ->orWhereIn('id_jabatan', $jabatanIds)
                ->orWhereIn('id_bidang', $bidangIds);
        });
    }
}
