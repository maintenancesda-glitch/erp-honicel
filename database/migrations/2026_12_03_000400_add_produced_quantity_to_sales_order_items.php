<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->decimal('produced_quantity', 15, 4)->default(0)->after('delivered_quantity');
        });

        // Backfill dari SPK yang sudah pernah menghasilkan barang.
        DB::table('work_orders')
            ->select('sales_order_item_id', DB::raw('SUM(produced_qty) as total_produced'))
            ->whereNotNull('sales_order_item_id')
            ->where('status', '!=', 'CANCELLED')
            ->groupBy('sales_order_item_id')
            ->get()
            ->each(function ($row) {
                DB::table('sales_order_items')
                    ->where('id', $row->sales_order_item_id)
                    ->update(['produced_quantity' => $row->total_produced]);
            });
    }

    public function down(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropColumn('produced_quantity');
        });
    }
};
