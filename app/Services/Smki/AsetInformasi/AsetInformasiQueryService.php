<?php

namespace App\Services\Smki\AsetInformasi;

use App\Models\SmkiAsetInformasiIntangible;
use App\Models\SmkiAsetInformasiUnitKerja;
use App\Models\SmkiFormulirAsetInformasi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class AsetInformasiQueryService
{
    private const STATS_CACHE_PREFIX = 'smki_aset_informasi_stats_v1_';
    private const STATS_VERSION_KEY = 'smki_aset_informasi_stats_ver';

    /**
     * Ambil daftar formulir + statistik KPI dengan caching ringan & query teroptimasi.
     */
    public function paginate(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);

        $query = SmkiFormulirAsetInformasi::query()
            ->with('user:id,name,email')
            ->withCount(['unitKerjaDetails', 'intangibleDetails'])
            ->orderByDesc('id');

        if ($search !== '') {
            $this->applySearch($query, $search);
        }

        $formulirs = $query->paginate($perPage);
        $knownTotal = $search === '' ? $formulirs->total() : null;

        return [
            'formulirs' => $formulirs,
            'stats' => $this->stats($knownTotal),
        ];
    }

    public function find(int $id): ?SmkiFormulirAsetInformasi
    {
        return SmkiFormulirAsetInformasi::query()
            ->with(['user:id,name,email', 'unitKerjaDetails', 'intangibleDetails'])
            ->find($id);
    }

    public function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    public static function flushStatsCache(): void
    {
        $ver = (int) Cache::get(self::STATS_VERSION_KEY, 1);
        Cache::put(self::STATS_VERSION_KEY, $ver + 1, 3600);
    }

    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.$search.'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('no_formulir', 'like', $like)
                ->orWhere('bidang_nama', 'like', $like)
                ->orWhere('klasifikasi_dokumen', 'like', $like)
                ->orWhereIn('id', $this->unitKerjaFormulirIds($like))
                ->orWhereIn('id', $this->intangibleFormulirIds($like));
        });
    }

    private function unitKerjaFormulirIds(string $like): Builder
    {
        return SmkiAsetInformasiUnitKerja::query()
            ->select('formulir_id')
            ->where(function (Builder $q) use ($like) {
                $q->where('nama_aset', 'like', $like)
                    ->orWhere('kode_aset', 'like', $like);
            });
    }

    private function intangibleFormulirIds(string $like): Builder
    {
        return SmkiAsetInformasiIntangible::query()
            ->select('formulir_id')
            ->where(function (Builder $q) use ($like) {
                $q->where('nama_aset', 'like', $like)
                    ->orWhere('layanan', 'like', $like);
            });
    }

    private function stats(?int $knownTotal = null): array
    {
        $user = auth()->user();
        $ver = (int) Cache::get(self::STATS_VERSION_KEY, 1);
        $scopeKey = ($user?->role ?? 'guest').'_'.($user?->bidang_id ?? 'all');
        $cacheKey = self::STATS_CACHE_PREFIX.$ver.'_'.$scopeKey;

        return Cache::remember($cacheKey, 30, fn () => $this->computeStats($knownTotal));
    }

    private function computeStats(?int $knownTotal = null): array
    {
        $unitQuery = SmkiAsetInformasiUnitKerja::query();
        $intangibleQuery = SmkiAsetInformasiIntangible::query();

        if (auth()->check()) {
            $visibleIds = $this->visibleFormulirIds();
            $unitQuery->whereIn('formulir_id', $visibleIds);
            $intangibleQuery->whereIn('formulir_id', $this->visibleFormulirIds());
        }

        $unitKerja = $unitQuery
            ->selectRaw(
                'COUNT(*) AS total, COALESCE(SUM(CASE WHEN klasifikasi = ? THEN 1 ELSE 0 END), 0) AS rahasia',
                ['Rahasia']
            )
            ->first();

        $totalDokumen = $knownTotal ?? SmkiFormulirAsetInformasi::query()->count();

        return [
            'total_dokumen' => $totalDokumen,
            'total_unit_kerja' => (int) ($unitKerja->total ?? 0),
            'total_intangible' => $intangibleQuery->count(),
            'total_rahasia' => (int) ($unitKerja->rahasia ?? 0),
        ];
    }

    private function visibleFormulirIds(): Builder
    {
        return SmkiFormulirAsetInformasi::query()->select('id');
    }
}
