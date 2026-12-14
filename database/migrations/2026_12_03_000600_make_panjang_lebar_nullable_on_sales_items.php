<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Honeycomb Core dijual per m² dan siku memakai Sisi A/B, sehingga
        // Panjang/Lebar tidak selalu diisi (mengikuti toggleMktSpecFields prototipe).
        foreach (['quotation_items', 'sales_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->decimal('length_mm', 10, 2)->nullable()->change();
                $table->decimal('width_mm', 10, 2)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['quotation_items', 'sales_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->decimal('length_mm', 10, 2)->nullable(false)->change();
                $table->decimal('width_mm', 10, 2)->nullable(false)->change();
            });
        }
    }
};
