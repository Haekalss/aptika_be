<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            if (!Schema::hasColumn('magangs', 'dpmpt_file')) {
                $table->string('dpmpt_file')->nullable()->after('nda_file');
            }
        });
    }

    public function down(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            if (Schema::hasColumn('magangs', 'dpmpt_file')) {
                $table->dropColumn('dpmpt_file');
            }
        });
    }
};
