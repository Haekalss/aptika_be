<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            if (!Schema::hasColumn('magangs', 'user_id')) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('magangs', 'email')) {
                $table->string('email')->nullable()->after('nama');
            }
        });
    }

    public function down(): void
    {
        Schema::table('magangs', function (Blueprint $table) {
            if (Schema::hasColumn('magangs', 'user_id')) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            }

            if (Schema::hasColumn('magangs', 'email')) {
                $table->dropColumn('email');
            }
        });
    }
};
