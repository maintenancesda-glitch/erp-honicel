<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('quote_date');
            $table->date('valid_until')->nullable();
            $table->enum('status', ['DRAFT', 'SENT', 'ACCEPTED', 'REJECTED', 'CONVERTED'])->default('DRAFT');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_percentage', 6, 2)->default(0);
            $table->decimal('tax_percentage', 6, 2)->default(11);
            $table->decimal('total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->enum('product_category', ['CORE', 'BOARD', 'PALLET', 'EDGE_PROTECTOR', 'DIE_CUT'])->default('BOARD');
            $table->decimal('length_mm', 10, 2);
            $table->decimal('width_mm', 10, 2);
            $table->decimal('thickness_mm', 10, 2);
            $table->decimal('cell_size_mm', 10, 2)->nullable();
            $table->string('cell_code', 10)->nullable();
            $table->decimal('roll_width_mm', 10, 2)->nullable();
            $table->foreignId('core_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('top_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('bottom_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('glue_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->enum('unit', ['PCS', 'SET', 'M2', 'METER', 'LAYER', 'PALLET'])->default('PCS');
            $table->decimal('component_per_set', 8, 2)->default(1);
            $table->decimal('side_a_mm', 10, 2)->nullable();
            $table->decimal('side_b_mm', 10, 2)->nullable();
            $table->decimal('waste_percentage', 6, 2)->default(10);
            $table->decimal('est_core_weight_kg', 15, 4)->default(0);
            $table->decimal('est_skin_weight_kg', 15, 4)->default(0);
            $table->decimal('est_glue_weight_kg', 15, 4)->default(0);
            $table->decimal('est_total_weight_kg', 15, 4)->default(0);
            $table->decimal('est_man_hours', 15, 4)->default(0);
            $table->decimal('est_lead_time_hours', 15, 4)->default(0);
            $table->decimal('est_hpp_per_pcs', 15, 2)->default(0);
            $table->decimal('margin_percentage', 6, 2)->default(25);
            $table->decimal('selling_price_per_pcs', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->json('calc_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->date('order_date');
            $table->date('delivery_date')->nullable();
            $table->enum('status', ['DRAFT', 'CONFIRMED', 'IN_PRODUCTION', 'SHIPPED', 'COMPLETED', 'CANCELLED'])->default('DRAFT');
            $table->decimal('total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('quotation_item_id')->nullable()->constrained('quotation_items')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->enum('product_category', ['CORE', 'BOARD', 'PALLET', 'EDGE_PROTECTOR', 'DIE_CUT'])->default('BOARD');
            $table->decimal('length_mm', 10, 2);
            $table->decimal('width_mm', 10, 2);
            $table->decimal('thickness_mm', 10, 2);
            $table->decimal('cell_size_mm', 10, 2)->nullable();
            $table->string('cell_code', 10)->nullable();
            $table->decimal('roll_width_mm', 10, 2)->nullable();
            $table->foreignId('core_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('top_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('bottom_paper_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('glue_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('delivered_quantity', 15, 4)->default(0);
            $table->enum('unit', ['PCS', 'SET', 'M2', 'METER', 'LAYER', 'PALLET'])->default('PCS');
            $table->decimal('component_per_set', 8, 2)->default(1);
            $table->decimal('side_a_mm', 10, 2)->nullable();
            $table->decimal('side_b_mm', 10, 2)->nullable();
            $table->decimal('waste_percentage', 6, 2)->default(10);
            $table->decimal('unit_weight_kg', 15, 4)->default(0);
            $table->decimal('total_weight_kg', 15, 4)->default(0);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->json('calc_snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }
};
