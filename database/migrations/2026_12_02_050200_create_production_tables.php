<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('production_line_id')->nullable()->constrained('production_lines')->nullOnDelete();
            $table->string('description');
            $table->decimal('target_qty', 15, 4);
            $table->decimal('produced_qty', 15, 4)->default(0);
            $table->enum('unit', ['PCS', 'SET', 'M2', 'METER', 'LAYER', 'PALLET'])->default('PCS');
            $table->date('scheduled_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->enum('shift', ['SHIFT_1', 'SHIFT_2', 'SHIFT_3'])->default('SHIFT_1');
            $table->unsignedInteger('sdm_count')->default(1);
            $table->decimal('waste_percentage', 6, 2)->default(10);
            $table->decimal('est_material_kg', 15, 4)->default(0);
            $table->decimal('est_lead_time_hours', 15, 4)->default(0);
            $table->decimal('est_man_hours', 15, 4)->default(0);
            $table->json('calc_snapshot')->nullable();
            $table->enum('status', ['DRAFT', 'APPROVED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'])->default('DRAFT');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('work_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials');
            $table->decimal('planned_qty', 15, 4)->default(0);
            $table->decimal('actual_qty', 15, 4)->default(0);
            $table->foreignId('unit_id')->constrained('units');
            $table->timestamps();
        });

        Schema::create('production_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders');
            $table->date('log_date');
            $table->enum('shift', ['SHIFT_1', 'SHIFT_2', 'SHIFT_3'])->default('SHIFT_1');
            $table->string('leader_name');
            $table->string('machine_name')->nullable();
            $table->decimal('good_qty', 15, 4)->default(0);
            $table->decimal('reject_qty', 15, 4)->default(0);
            $table->decimal('good_weight_kg', 15, 4)->default(0);
            $table->decimal('setup_weight_kg', 15, 4)->default(0);
            $table->decimal('trim_weight_kg', 15, 4)->default(0);
            $table->decimal('reject_weight_kg', 15, 4)->default(0);
            $table->decimal('core_paper_used_kg', 15, 4)->default(0);
            $table->decimal('skin_paper_used_kg', 15, 4)->default(0);
            $table->decimal('glue_used_kg', 15, 4)->default(0);
            $table->unsignedInteger('downtime_minutes')->default(0);
            $table->text('issue_notes')->nullable();
            $table->enum('status', ['DRAFT', 'POSTED'])->default('DRAFT');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_logs');
        Schema::dropIfExists('work_order_materials');
        Schema::dropIfExists('work_orders');
    }
};
