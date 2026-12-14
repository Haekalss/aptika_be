<?php

namespace App\Services;

use App\Services\NavBot\Concerns\ScopesNavBotModules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Konteks data untuk NavBot (FE), dipakai sebagai tool oleh LLM.
 *
 * Definisi modul terpusat di config/nav-bot.php (label, tabel, kolom).
 * Cache summary dipakai bersama per cakupan otorisasi (admin / per bidang),
 * bukan per user.
 */
class NavBotContextService
{
    use ScopesNavBotModules;

    /** @return array<string, array{table: string, select: array, search: array, scope_via?: array, global?: bool}> */
    private function modules(): array
    {
        return config('nav-bot.modules', []);
    }

    private function safeCount(array $module, $user): ?int
    {
        $table = $module['table'];
        if (! Schema::hasTable($table)) {
            return null;
        }

        return (int) $this->scopedQuery($table, $module, $user)->count("{$table}.id");
    }

    private function recentRecords(array $module, $user, int $limit = 5): Collection
    {
        $table = $module['table'];
        if (! Schema::hasTable($table)) {
            return collect();
        }
        $select = $this->existingColumns($table, $module['select'] ?? ['id']);
        if ($select === []) {
            return collect();
        }
        $query = $this->scopedQuery($table, $module, $user)->select($select);
        if (Schema::hasColumn($table, 'id')) {
            $query->orderByDesc("{$table}.id");
        }

        return $query->limit($limit)->get();
    }

    private function safeRecentRecords(array $module, $user, string $label): Collection
    {
        try {
            return $this->recentRecords($module, $user);
        } catch (\Throwable $e) {
            Log::warning("[nav-bot] recentRecords gagal untuk modul {$label}: {$e->getMessage()}");

            return collect();
        }
    }

    public function summaryData($user): array
    {
        // Hanya data agregat yang di-cache per cakupan. Identitas user
        // dirakit per respons di luar cache agar tidak tertukar antar-user
        // sebidang (cache key dibagi per bidang/admin).
        $cached = Cache::remember($this->cacheKeyFor($user), 30, function () use ($user) {
            $counts = [];
            foreach ($this->modules() as $label => $module) {
                try {
                    $count = $this->safeCount($module, $user);
                } catch (\Throwable $e) {
                    Log::warning("[nav-bot] safeCount gagal untuk modul {$label}: {$e->getMessage()}");

                    continue;
                }
                if ($count !== null) {
                    $counts[$label] = $count;
                }
            }

            $rekamanModule = $this->modules()['smki_daftar_rekaman'] ?? []
                + ['table' => 'smki_daftar_rekamans', 'select' => ['id', 'judul', 'created_at']];
            $rfcModule = $this->modules()['perubahan_it_rfc'] ?? []
                + ['table' => 'permohonan_tis', 'select' => ['id', 'no_rfc', 'nama_aplikasi', 'status', 'created_at']];

            return [
                'total_per_modul' => $counts,
                'rekaman_terbaru' => $this->safeRecentRecords($rekamanModule, $user, 'smki_daftar_rekaman'),
                'rfc_terbaru' => $this->safeRecentRecords($rfcModule, $user, 'perubahan_it_rfc'),
            ];
        });

        return [
            'user' => [
                'name' => $user?->name,
                'role' => $user?->role,
            ],
            'scope_bidang_id' => $this->isAdminAptika($user) ? null : ($user?->bidang_id),
            'total_per_modul' => $cached['total_per_modul'],
            'rekaman_terbaru' => $cached['rekaman_terbaru'],
            'rfc_terbaru' => $cached['rfc_terbaru'],
        ];
    }

    /** @return array<string, Collection> hasil per label modul (maks 5 baris/modul) */
    public function searchModules($user, string $q): array
    {
        // Escape wildcard LIKE agar %, _ dan \ dari pengguna diperlakukan
        // harfiah, bukan sebagai pola.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $like = '%'.$escaped.'%';
        $results = [];

        foreach ($this->modules() as $label => $module) {
            try {
                $table = $module['table'];
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $searchColumns = $this->existingColumns($table, $module['search'] ?? []);
                $select = $this->existingColumns($table, $module['select'] ?? ['id']);
                if ($searchColumns === [] || $select === []) {
                    continue;
                }

                $hasJoin = isset($module['scope_via']);
                $qualify = fn (string $column) => ($hasJoin && ! str_contains($column, '.'))
                    ? "{$table}.{$column}"
                    : $column;

                $rows = $this->scopedQuery($table, $module, $user)
                    ->select($select)
                    ->where(function (Builder $query) use ($searchColumns, $like, $qualify) {
                        foreach ($searchColumns as $index => $column) {
                            $boolean = $index === 0 ? 'and' : 'or';
                            $query->whereRaw(
                                $qualify($column)." LIKE ? ESCAPE '\\'",
                                [$like],
                                $boolean
                            );
                        }
                    });

                if (Schema::hasColumn($table, 'id')) {
                    $rows->orderByDesc("{$table}.id");
                }

                $found = $rows->limit(5)->get();
                if ($found->isNotEmpty()) {
                    $results[$label] = $found;
                }
            } catch (\Throwable $e) {
                Log::warning("[nav-bot] searchModules gagal untuk modul {$label}: {$e->getMessage()}");

                continue;
            }
        }

        return $results;
    }
}
