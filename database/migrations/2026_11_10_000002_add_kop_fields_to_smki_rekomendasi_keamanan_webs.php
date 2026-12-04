<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('smki_rekomendasi_keamanan_webs', function (Blueprint $table) {
            if (!Schema::hasColumn('smki_rekomendasi_keamanan_webs', 'no_revisi')) {
                $table->string('no_revisi', 50)->default('0.0')->after('no_dokumen');
            }
            if (!Schema::hasColumn('smki_rekomendasi_keamanan_webs', 'tanggal_berlaku')) {
                $table->date('tanggal_berlaku')->nullable()->after('no_revisi');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('smki_rekomendasi_keamanan_webs', function (Blueprint $table) {
            $table->dropColumn(['no_revisi', 'tanggal_berlaku']);
        });
    }
};

