<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('smki_fr042_rekomendasis')) {
            Schema::create('smki_fr042_rekomendasis', function (Blueprint $table) {
                $table->id();
                $table->string('no_dokumen')->unique()->index();
                $table->string('no_revisi', 50)->nullable()->default('0.0');
                $table->date('tanggal_terbit')->nullable();
                $table->unsignedBigInteger('aplikasi_id')->nullable()->index();

                $table->string('nama_instansi')->nullable();
                $table->string('nama_aplikasi')->index();
                $table->string('pic')->nullable();
                $table->string('jabatan')->nullable();
                $table->date('tanggal_penilaian')->nullable();
                $table->string('status', 50)->default('Dalam Proses')->index();

                $table->unsignedSmallInteger('total_items')->default(0);
                $table->unsignedSmallInteger('items_done')->default(0);
                $table->unsignedSmallInteger('items_not_done')->default(0);
                $table->unsignedSmallInteger('items_na')->default(0);
                $table->decimal('compliance_rate', 5, 2)->default(0.00);

                $table->unsignedBigInteger('bidang_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->softDeletes();
                $table->timestamps();

                $table->foreign('aplikasi_id')->references('id')->on('aset_sistem_informasi')->nullOnDelete();
                $table->foreign('bidang_id')->references('id')->on('bidangs')->nullOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('smki_fr042_rekomendasi_items')) {
            Schema::create('smki_fr042_rekomendasi_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('fr042_id')->index();
                $table->string('kode_kategori', 5)->index(); // A..M
                $table->string('nama_kategori');
                $table->unsignedSmallInteger('no_item')->default(1);
                $table->unsignedSmallInteger('urutan')->default(1);
                $table->text('rekomendasi');
                $table->string('checklist_penerapan', 15)->default('Not Done'); // Done, Not Done, N/A
                $table->text('evidence')->nullable();
                $table->timestamps();

                $table->foreign('fr042_id')
                    ->references('id')
                    ->on('smki_fr042_rekomendasis')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('smki_fr042_rekomendasi_items');
        Schema::dropIfExists('smki_fr042_rekomendasis');
    }
};
