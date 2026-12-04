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
        // 1. Tabel Utama Rekomendasi Minimum Keamanan Web (FR-041)
        if (!Schema::hasTable('smki_rekomendasi_keamanan_webs')) {
            Schema::create('smki_rekomendasi_keamanan_webs', function (Blueprint $table) {
                $table->id();
                $table->string('no_dokumen', 100)->default('FR-041-SMKI')->index();
                $table->string('nama_instansi');
                $table->string('nama_aplikasi')->index();
                $table->string('pic');
                $table->string('jabatan')->nullable();
                $table->date('tanggal_penilaian')->index();

                // Ringkasan Capaian Penilaian
                $table->unsignedSmallInteger('total_done')->default(0);
                $table->unsignedSmallInteger('total_not_done')->default(0);
                $table->unsignedSmallInteger('total_na')->default(0);
                $table->decimal('compliance_score', 5, 2)->default(0.00); // persentase Done / (Done + Not Done)

                // Multi-tenancy & Auditor / Penginput
                $table->unsignedBigInteger('bidang_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();

                $table->softDeletes();
                $table->timestamps();

                $table->foreign('bidang_id', 'fk_smki_rkw_bidang')->references('id')->on('bidangs')->nullOnDelete();
                $table->foreign('user_id', 'fk_smki_rkw_user')->references('id')->on('users')->nullOnDelete();
            });
        }

        // 2. Tabel Detail 75 Poin Checklist Rekomendasi (Kategori A s/d M)
        if (!Schema::hasTable('smki_rekomendasi_keamanan_web_checklists')) {
            Schema::create('smki_rekomendasi_keamanan_web_checklists', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('rekomendasi_keamanan_web_id')->index();
                $table->char('kategori_kode', 1)->index(); // A, B, C, ... M
                $table->string('kategori_nama', 150);
                $table->unsignedSmallInteger('nomor_butir')->default(1);
                $table->text('rekomendasi');
                $table->enum('status', ['Done', 'Not Done', 'N/A'])->default('Not Done')->index();
                $table->text('evidence')->nullable();

                $table->timestamps();

                $table->foreign('rekomendasi_keamanan_web_id', 'fk_smki_rkw_chk_parent')
                    ->references('id')
                    ->on('smki_rekomendasi_keamanan_webs')
                    ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('smki_rekomendasi_keamanan_web_checklists');
        Schema::dropIfExists('smki_rekomendasi_keamanan_webs');
    }
};
