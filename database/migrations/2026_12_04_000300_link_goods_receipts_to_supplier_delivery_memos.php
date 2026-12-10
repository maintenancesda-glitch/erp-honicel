<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tanpa foreign key agar tetap kompatibel dengan SQLite (index saja).
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_delivery_memo_id')->nullable()->index()->after('purchase_order_id');
        });

        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_delivery_memo_item_id')->nullable()->index()->after('purchase_order_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->dropColumn('supplier_delivery_memo_item_id');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropColumn('supplier_delivery_memo_id');
        });
    }
};
