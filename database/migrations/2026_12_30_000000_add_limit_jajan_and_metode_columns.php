<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('santri') && ! Schema::hasColumn('santri', 'limit_jajan')) {
            Schema::table('santri', function (Blueprint $table) {
                $table->decimal('limit_jajan', 15, 2)->default(0);
            });
        }

        if (Schema::hasTable('transaksi') && ! Schema::hasColumn('transaksi', 'metode')) {
            Schema::table('transaksi', function (Blueprint $table) {
                $table->string('metode', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaksi') && Schema::hasColumn('transaksi', 'metode')) {
            Schema::table('transaksi', function (Blueprint $table) {
                $table->dropColumn('metode');
            });
        }

        if (Schema::hasTable('santri') && Schema::hasColumn('santri', 'limit_jajan')) {
            Schema::table('santri', function (Blueprint $table) {
                $table->dropColumn('limit_jajan');
            });
        }
    }
};
