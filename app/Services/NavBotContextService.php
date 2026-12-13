<?php

namespace App\Services;

use App\Services\NavBot\Concerns\ScopesNavBotModules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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

    public function summaryData($user): array
    {
        return Cache::remember($this->cacheKeyFor($user), 30, function () use ($user) {
            $counts = [];
            foreach ($this->modules() as $label => $module) {
                $count = $this->safeCount($module, $user);
                if ($count !== null) {
                    $counts[$label] = $count;
                }
            }

            $rekamanModule = $this->modules()['smki_daftar_rekaman'] ?? []
                + ['table' => 'smki_daftar_rekamans', 'select' => ['id', 'judul', 'created_at']];
            $rfcModule = $this->modules()['perubahan_it_rfc'] ?? []
                + ['table' => 'permohonan_tis', 'select' => ['id', 'no_rfc', 'nama_aplikasi', 'status', 'created_at']];

            return [
                'user' => [
                    'name' => $user?->name,
                    'role' => $user?->role,
                ],
                'scope_bidang_id' => $this->isAdminAptika($user) ? null : ($user?->bidang_id),
                'total_per_modul' => $counts,
                'rekaman_terbaru' => $this->recentRecords($rekamanModule, $user),
                'rfc_terbaru' => $this->recentRecords($rfcModule, $user),
            ];
        });
    }

    /** @return array<string, Collection> hasil per label modul (maks 5 baris/modul) */
    public function searchModules($user, string $q): array
    {
        $like = '%'.$q.'%';
        $results = [];

        foreach ($this->modules() as $label => $module) {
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
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $query->{$method}($qualify($column), 'like', $like);
                    }
                });

            if (Schema::hasColumn($table, 'id')) {
                $rows->orderByDesc("{$table}.id");
            }

            $found = $rows->limit(5)->get();
            if ($found->isNotEmpty()) {
                $results[$label] = $found;
            }
        }

        return $results;
    }
}
