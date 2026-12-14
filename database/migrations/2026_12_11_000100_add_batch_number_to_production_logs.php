<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->string('batch_number', 40)->nullable()->after('id');
        });

        Schema::table('production_logs', function (Blueprint $table) {
            $table->unique('batch_number');
        });
    }

    public function down(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->dropUnique(['batch_number']);
            $table->dropColumn('batch_number');
        });
    }
};
