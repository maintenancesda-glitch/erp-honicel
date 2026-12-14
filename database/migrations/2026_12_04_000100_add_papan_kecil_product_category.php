<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORIES = ['CORE', 'BOARD', 'PALLET', 'EDGE_PROTECTOR', 'DIE_CUT', 'PAPAN_KECIL'];

    public function up(): void
    {
        // Kategori baru "Papan Potong Kecil" (deskripsi PPK).
        Schema::table('products', function (Blueprint $table) {
            $table->enum('category', self::CATEGORIES)->change();
        });

        foreach (['quotation_items', 'sales_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->enum('product_category', self::CATEGORIES)->default('BOARD')->change();
            });
        }
    }

    public function down(): void
    {
        $categories = ['CORE', 'BOARD', 'PALLET', 'EDGE_PROTECTOR', 'DIE_CUT'];

        Schema::table('products', function (Blueprint $table) use ($categories) {
            $table->enum('category', $categories)->change();
        });

        foreach (['quotation_items', 'sales_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($categories) {
                $table->enum('product_category', $categories)->default('BOARD')->change();
            });
        }
    }
};
