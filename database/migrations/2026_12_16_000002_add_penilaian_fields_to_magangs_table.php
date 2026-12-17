<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            if (!Schema::hasColumn('magangs', 'penilaian_kampus_file')) {
                $table->string('penilaian_kampus_file')->nullable()->after('dpmpt_file');
            }
            if (!Schema::hasColumn('magangs', 'penilaian_hasil_file')) {
                $table->string('penilaian_hasil_file')->nullable()->after('penilaian_kampus_file');
            }
            if (!Schema::hasColumn('magangs', 'nilai_akhir')) {
                $table->decimal('nilai_akhir', 5, 2)->nullable()->after('penilaian_hasil_file');
            }
            if (!Schema::hasColumn('magangs', 'catatan_penilaian')) {
                $table->text('catatan_penilaian')->nullable()->after('nilai_akhir');
            }
            if (!Schema::hasColumn('magangs', 'dinilai_oleh')) {
                $table->string('dinilai_oleh')->nullable()->after('catatan_penilaian');
            }
            if (!Schema::hasColumn('magangs', 'dinilai_at')) {
                $table->timestamp('dinilai_at')->nullable()->after('dinilai_oleh');
            }
        });
    }

    public function down(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            foreach ([
                'dinilai_at',
                'dinilai_oleh',
                'catatan_penilaian',
                'nilai_akhir',
                'penilaian_hasil_file',
                'penilaian_kampus_file',
            ] as $col) {
                if (Schema::hasColumn('magangs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
