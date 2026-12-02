<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Status turunan (dihitung ulang oleh CustomerPurchaseOrderStatusService).
        Schema::table('customer_purchase_orders', function (Blueprint $table) {
            $table->string('stock_status', 20)->nullable()->after('status');
            $table->string('fulfillment_status', 20)->default('OPEN')->after('stock_status');
        });

        Schema::table('customer_purchase_order_items', function (Blueprint $table) {
            $table->string('stock_status', 20)->nullable()->after('delivered_quantity');
            $table->string('fulfillment_status', 20)->default('OPEN')->after('stock_status');
            $table->decimal('stock_available_qty', 15, 4)->default(0)->after('fulfillment_status');
            $table->decimal('shortage_qty', 15, 4)->default(0)->after('stock_available_qty');
        });

        // Tanpa foreign key agar tetap kompatibel dengan SQLite (index saja).
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_purchase_order_item_id')->nullable()->index()->after('sales_order_id');
        });

        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_purchase_order_id')->nullable()->index()->after('sales_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropColumn('customer_purchase_order_id');
        });

        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropColumn('customer_purchase_order_item_id');
        });

        Schema::table('customer_purchase_order_items', function (Blueprint $table) {
            $table->dropColumn(['stock_status', 'fulfillment_status', 'stock_available_qty', 'shortage_qty']);
        });

        Schema::table('customer_purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['stock_status', 'fulfillment_status']);
        });
    }
};
