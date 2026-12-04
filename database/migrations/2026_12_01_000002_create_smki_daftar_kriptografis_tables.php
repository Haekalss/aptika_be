<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('smki_daftar_kriptografis')) {
            Schema::create('smki_daftar_kriptografis', function (Blueprint $table) {
                $table->id();
                $table->string('no_dokumen')->unique()->index();
                $table->string('kategori_dokumen', 100)->default('Internal');
                $table->string('versi', 30)->default('1.0');
                $table->date('tanggal_berlaku_efektif')->nullable();
                $table->date('terakhir_update')->nullable();
                $table->string('disusun_oleh', 150)->nullable()->default('Tim SMKI');
                $table->string('diperiksa_oleh', 150)->nullable()->default('Sekretaris SMKI');
                $table->string('status', 50)->default('Aktif')->index(); // Aktif, Draft, Arsip

                $table->unsignedBigInteger('bidang_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();

                $table->softDeletes();
                $table->timestamps();

                $table->foreign('bidang_id')->references('id')->on('bidangs')->nullOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('smki_daftar_kriptografi_items')) {
            Schema::create('smki_daftar_kriptografi_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('daftar_kriptografi_id')->index();
                $table->unsignedSmallInteger('urutan')->default(1);
                $table->string('enkripsi', 150);
                $table->string('tempat_diterapkan', 255);
                $table->string('algoritma_enkripsi', 150)->nullable();
                $table->string('key_management', 150)->nullable();
                $table->string('pemegang_kunci', 150)->nullable();
                $table->string('penerbit', 150)->nullable();
                $table->timestamps();

                $table->foreign('daftar_kriptografi_id')
                    ->references('id')
                    ->on('smki_daftar_kriptografis')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('smki_daftar_kriptografi_items');
        Schema::dropIfExists('smki_daftar_kriptografis');
    }
};
