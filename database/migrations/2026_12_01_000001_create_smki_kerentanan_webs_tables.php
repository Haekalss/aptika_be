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
        if (!Schema::hasTable('smki_kerentanan_webs')) {
            Schema::create('smki_kerentanan_webs', function (Blueprint $table) {
                $table->id();
                $table->string('no_dokumen')->unique()->index();
                $table->string('no_revisi', 50)->nullable()->default('0.0');
                $table->date('tanggal_terbit')->nullable();

                // Relasi opsional ke master aset sistem informasi (FR-036)
                $table->unsignedBigInteger('aplikasi_id')->nullable()->index();

                // Metadata dokumen sesuai formulir checklist kerentanan web
                $table->string('nama_instansi')->nullable();
                $table->string('nama_aplikasi')->index();
                $table->string('pic')->nullable();
                $table->string('jabatan')->nullable();
                $table->date('tanggal_penilaian')->nullable();

                $table->string('status')->default('Dalam Proses')->index(); // Selesai, Dalam Proses, Menunggu, Draft

                // Pengesahan penilai / auditor & spesimen TTE
                $table->string('kota')->nullable()->default('Bandung');
                $table->date('tanggal_pengesahan')->nullable();
                $table->string('nama_penilai')->nullable();
                $table->string('nip_penilai')->nullable();
                $table->string('jabatan_penilai')->nullable();

                // Ringkasan hasil checklist
                $table->unsignedSmallInteger('total_items')->default(0);
                $table->unsignedSmallInteger('items_done')->default(0);
                $table->unsignedSmallInteger('items_not_done')->default(0);
                $table->unsignedSmallInteger('items_na')->default(0);
                $table->decimal('compliance_rate', 5, 2)->default(0.00);

                // Multi-tenancy & User
                $table->unsignedBigInteger('bidang_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();

                $table->softDeletes();
                $table->timestamps();

                $table->foreign('aplikasi_id')->references('id')->on('aset_sistem_informasi')->nullOnDelete();
                $table->foreign('bidang_id')->references('id')->on('bidangs')->nullOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('smki_kerentanan_web_items')) {
            Schema::create('smki_kerentanan_web_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kerentanan_web_id')->index();
                $table->unsignedSmallInteger('no_kategori')->default(1);
                $table->string('jenis_kerentanan')->index();
                $table->string('sub_kategori')->nullable();
                $table->unsignedSmallInteger('urutan')->default(1);
                $table->string('status_checkbox', 15)->default('Not Done'); // Done, Not Done, N/A
                $table->text('aktivitas');
                $table->text('keterangan')->nullable();

                $table->timestamps();

                $table->foreign('kerentanan_web_id')
                    ->references('id')
                    ->on('smki_kerentanan_webs')
                    ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('smki_kerentanan_web_items');
        Schema::dropIfExists('smki_kerentanan_webs');
    }
};
