<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfMissing(
            'daftar_aset_tis',
            ['bidang_id', 'deleted_at', 'id'],
            'daftar_aset_ti_bidang_deleted_id_idx'
        );

        $this->addIndexIfMissing(
            'daftar_aset_tis',
            ['deleted_at', 'id'],
            'daftar_aset_ti_deleted_id_idx'
        );

        $this->addIndexIfMissing(
            'daftar_aset_tis',
            ['created_at'],
            'daftar_aset_ti_created_at_idx'
        );
    }

    public function down(): void
    {
        $this->dropIndexIfExists('daftar_aset_tis', 'daftar_aset_ti_bidang_deleted_id_idx');
        $this->dropIndexIfExists('daftar_aset_tis', 'daftar_aset_ti_deleted_id_idx');
        $this->dropIndexIfExists('daftar_aset_tis', 'daftar_aset_ti_created_at_idx');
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
