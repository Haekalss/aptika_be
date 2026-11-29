<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mempercepat list FR-028: WHERE bidang_id = ? AND deleted_at IS NULL ORDER BY id DESC
        $this->addIndexIfMissing(
            'smki_formulir_aset_informasis',
            ['bidang_id', 'deleted_at', 'id'],
            'smki_fr028_bidang_deleted_id_idx'
        );

        // Mempercepat eager load relasi terurut dan COUNT per formulir.
        $this->addIndexIfMissing(
            'smki_aset_informasi_unit_kerjas',
            ['formulir_id', 'no_urut'],
            'smki_fr028_unit_formulir_no_urut_idx'
        );

        // Mempercepat statistik "total rahasia" per formulir.
        $this->addIndexIfMissing(
            'smki_aset_informasi_unit_kerjas',
            ['formulir_id', 'klasifikasi'],
            'smki_fr028_unit_formulir_klasifikasi_idx'
        );

        $this->addIndexIfMissing(
            'smki_aset_informasi_intangibles',
            ['formulir_id', 'no_urut'],
            'smki_fr028_intangible_formulir_no_urut_idx'
        );
    }

    public function down(): void
    {
        $this->dropIndexIfExists('smki_formulir_aset_informasis', 'smki_fr028_bidang_deleted_id_idx');
        $this->dropIndexIfExists('smki_aset_informasi_unit_kerjas', 'smki_fr028_unit_formulir_no_urut_idx');
        $this->dropIndexIfExists('smki_aset_informasi_unit_kerjas', 'smki_fr028_unit_formulir_klasifikasi_idx');
        $this->dropIndexIfExists('smki_aset_informasi_intangibles', 'smki_fr028_intangible_formulir_no_urut_idx');
    }

    private function addIndexIfMissing(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table) || $this->hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
            $blueprint->index($columns, $name);
        });
    }

    private function dropIndexIfExists(string $table, string $name): void
    {
        if (! Schema::hasTable($table) || ! $this->hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name) {
            $blueprint->dropIndex($name);
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }
};
