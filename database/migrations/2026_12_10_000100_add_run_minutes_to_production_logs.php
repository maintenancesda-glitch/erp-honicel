<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            // Waktu jalan mesin aktual dalam menit. Bila kosong, OEE memakai
            // asumsi 480 menit shift dikurangi downtime yang dilaporkan.
            $table->unsignedSmallInteger('run_minutes')->nullable()->after('downtime_category');
        });
    }

    public function down(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->dropColumn('run_minutes');
        });
    }
};
