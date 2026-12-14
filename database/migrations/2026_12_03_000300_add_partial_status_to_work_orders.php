<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->enum('status', ['DRAFT', 'APPROVED', 'IN_PROGRESS', 'PARTIAL', 'COMPLETED', 'CANCELLED'])
                ->default('DRAFT')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->enum('status', ['DRAFT', 'APPROVED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'])
                ->default('DRAFT')
                ->change();
        });
    }
};
