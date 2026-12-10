<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->decimal('qty_ordered', 15, 4)->nullable()->after('purchase_order_item_id');
            $table->decimal('qty_reject', 15, 4)->default(0)->after('quantity');
            $table->string('discrepancy_type', 20)->nullable()->after('qty_reject');
            $table->text('discrepancy_reason')->nullable()->after('discrepancy_type');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->dropColumn(['qty_ordered', 'qty_reject', 'discrepancy_type', 'discrepancy_reason']);
        });
    }
};
