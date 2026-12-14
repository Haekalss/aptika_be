<?php

namespace App\Services\NavBot\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scoping bidang untuk modul NavBot (mengikuti trait BelongsToBidang):
 * user biasa hanya melihat data bidangnya, admin Aptika melihat semua.
 * Modul tanpa mekanisme scoping yang jelas bersifat fail-closed,
 * kecuali yang ditandai 'global' secara eksplisit di config.
 */
trait ScopesNavBotModules
{
    private function isAdminAptika($user): bool
    {
        return $user && method_exists($user, 'isAdminAptika') && $user->isAdminAptika();
    }

    private function cacheKeyFor($user): string
    {
        // Suffix _v2: payload cache lama memuat field identitas user;
        // versi baru hanya menyimpan data agregat per cakupan.
        return $this->isAdminAptika($user)
            ? 'navbot_summary_admin_v2'
            : 'navbot_summary_bidang_v2_'.($user?->bidang_id ?? 'null');
    }

    /**
     * Kolom dari daftar konfigurasi yang benar-benar ada di tabel terkait.
     * Entri boleh berbentuk "kolom" atau "tabel.kolom" (untuk query join).
     */
    private function existingColumns(string $table, array $candidates): array
    {
        return array_values(array_filter($candidates, function ($column) use ($table) {
            if (str_contains($column, '.')) {
                [$prefixTable, $prefixColumn] = explode('.', $column, 2);

                return Schema::hasColumn($prefixTable, $prefixColumn);
            }

            return Schema::hasColumn($table, $column);
        }));
    }

    /**
     * Query dasar satu modul, sudah di-scope bidang bila berlaku:
     * - tabel dengan kolom bidang_id: filter langsung
     * - modul dengan scope_via (mis. tasks via boards): join + filter
     */
    private function scopedQuery(string $table, array $module, $user): Builder
    {
        $query = DB::table($table);

        if ($user && ! $this->isAdminAptika($user) && empty($module['global'])) {
            if (isset($module['scope_via'])) {
                $via = $module['scope_via'];
                if (Schema::hasTable($via['table']) && Schema::hasColumn($via['table'], 'bidang_id')) {
                    $query->join(
                        $via['table'],
                        "{$table}.{$via['foreign_key']}",
                        '=',
                        "{$via['table']}.{$via['key']}"
                    );
                    $query->where("{$via['table']}.bidang_id", $user->bidang_id);
                } else {
                    // Relasi scope tidak valid = konfigurasi rusak; fail-closed,
                    // jangan join tanpa filter (bocor) atau error SQL (500).
                    $query->whereRaw('1 = 0');
                }
            } elseif (Schema::hasColumn($table, 'bidang_id')) {
                $query->where("{$table}.bidang_id", $user->bidang_id);
            } else {
                // Fail-closed: modul tanpa mekanisme scoping yang jelas
                // tidak boleh bocor ke semua bidang secara diam-diam.
                $query->whereRaw('1 = 0');
            }
        }

        // Query mentah melewati scope SoftDeletes model — tiru secara manual.
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull("{$table}.deleted_at");
        }

        return $query;
    }
}
