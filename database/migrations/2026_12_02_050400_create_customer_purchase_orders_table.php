<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60);
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('order_date');
            $table->date('requested_delivery_date')->nullable();
            $table->enum('status', [
                'PENDING', 'READY', 'ON_PROGRESS', 'HOLD', 'NO_MATERIAL', 'SHIPPED', 'CANCELLED',
            ])->default('PENDING');
            $table->decimal('total', 15, 2)->default(0);
            $table->string('sales_name')->nullable();
            $table->string('pic_name')->nullable();
            $table->string('pic_phone', 30)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['customer_id', 'number']);
        });

        Schema::create('customer_purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->enum('item_type', ['HONEYCOMB', 'PAPAN', 'PAPAN_KECIL', 'ASSEMBLING', 'CNC', 'SIKU'])->default('HONEYCOMB');
            $table->string('cell_code', 10)->nullable();
            $table->decimal('length_mm', 15, 4)->default(0);
            $table->decimal('width_mm', 15, 4)->default(0);
            $table->decimal('thickness_mm', 15, 4)->default(0);
            $table->decimal('quantity', 15, 4);
            $table->decimal('delivered_quantity', 15, 4)->default(0);
            $table->enum('unit', ['PCS', 'SET', 'M2', 'METER', 'LAYER', 'PALLET'])->default('PCS');
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->timestamps();
        });

        // Tanpa foreign key agar kompatibel dengan SQLite (produksi MySQL tetap punya index).
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->foreignId('customer_purchase_order_id')->nullable()->after('customer_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn('customer_purchase_order_id');
        });

        Schema::dropIfExists('customer_purchase_order_items');
        Schema::dropIfExists('customer_purchase_orders');
    }
};
