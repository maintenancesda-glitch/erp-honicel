<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_delivery_memos', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->date('memo_date');
            $table->date('requested_delivery_date')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('pic_name')->nullable();
            $table->string('pic_phone', 30)->nullable();
            $table->string('vehicle_info')->nullable();
            $table->enum('status', ['DRAFT', 'SENT', 'RECEIVED', 'CLOSED', 'CANCELLED'])->default('DRAFT');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['purchase_order_id', 'status']);
        });

        Schema::create('supplier_delivery_memo_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_delivery_memo_id')->constrained('supplier_delivery_memos')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('material_id')->constrained('materials');
            $table->decimal('quantity', 15, 4);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_delivery_memo_items');
        Schema::dropIfExists('supplier_delivery_memos');
    }
};
