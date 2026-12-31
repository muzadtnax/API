<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('request_penarikan', 'metode')) {
            Schema::table('request_penarikan', function (Blueprint $table) {
                $table->string('metode', 30)->nullable()->after('deskripsi');
            });
        }

        if (! Schema::hasColumn('request_penarikan', 'tujuan')) {
            Schema::table('request_penarikan', function (Blueprint $table) {
                $table->string('tujuan', 150)->nullable()->after('metode');
            });
        }
    }

    public function down(): void
    {
        Schema::table('request_penarikan', function (Blueprint $table) {
            $table->dropColumn(['metode', 'tujuan']);
        });
    }
};
