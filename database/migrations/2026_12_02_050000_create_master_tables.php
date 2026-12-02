<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->enum('category', ['PAPER_ROLL', 'GLUE', 'PACKAGING', 'SPAREPART']);
            $table->enum('paper_type', ['KRAFT', 'MEDIUM', 'TESTLINER', 'CHIPBOARD', 'WHITE_KRAFT'])->nullable();
            $table->decimal('gsm', 10, 2)->nullable();
            $table->decimal('caliper_mm', 10, 4)->nullable();
            $table->decimal('d_alpha', 8, 4)->nullable();
            $table->decimal('k_factor', 8, 5)->nullable();
            $table->decimal('roll_width_mm', 10, 2)->nullable();
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('min_stock', 15, 4)->default(0);
            $table->decimal('last_purchase_price', 15, 2)->default(0);
            $table->decimal('avg_price', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_active']);
        });

        Schema::create('material_rolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->string('roll_code')->unique();
            $table->decimal('initial_weight_kg', 15, 4);
            $table->decimal('current_weight_kg', 15, 4);
            $table->decimal('width_mm', 10, 2)->nullable();
            $table->enum('status', ['AVAILABLE', 'IN_USE', 'EMPTY'])->default('AVAILABLE');
            $table->timestamps();
        });

        Schema::create('core_cell_factors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->decimal('cell_size_mm', 10, 2);
            $table->decimal('b_factor', 10, 4);
            $table->decimal('f_factor', 10, 4);
            $table->decimal('alpha_deg', 8, 2);
            $table->decimal('paper_gsm', 10, 2)->nullable();
            $table->decimal('core_density_factor', 10, 4)->default(1);
            $table->string('pipe_label')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('production_lines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->enum('process_type', ['ECK', 'LAMINATING', 'CUTTING', 'CNC', 'ASSEMBLING', 'ANGLEBOARD', 'SLITTING', 'PRESS', 'OTHER']);
            $table->decimal('speed_min', 12, 2)->default(0);
            $table->decimal('speed_avg', 12, 2)->default(0);
            $table->decimal('speed_max', 12, 2)->default(0);
            $table->decimal('efficiency_pct', 6, 2)->default(80);
            $table->decimal('hours_per_day', 6, 2)->default(8);
            $table->unsignedInteger('standard_sdm')->default(1);
            $table->decimal('opex_per_hour', 15, 2)->default(0);
            $table->decimal('capex_per_hour', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_line_id')->nullable()->constrained('production_lines')->nullOnDelete();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->enum('process_type', ['ECK', 'LAMINATING', 'CUTTING', 'CNC', 'ASSEMBLING', 'ANGLEBOARD', 'SLITTING', 'PRESS', 'OTHER']);
            $table->decimal('capacity_per_hour', 15, 4)->default(0);
            $table->unsignedInteger('standard_sdm')->default(1);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->enum('category', ['CORE', 'BOARD', 'PALLET', 'EDGE_PROTECTOR', 'DIE_CUT']);
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('length_mm', 10, 2)->nullable();
            $table->decimal('width_mm', 10, 2)->nullable();
            $table->decimal('thickness_mm', 10, 2)->nullable();
            $table->decimal('cell_size_mm', 10, 2)->nullable();
            $table->decimal('standard_weight_kg', 15, 4)->nullable();
            $table->decimal('std_selling_price', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('npwp')->nullable();
            $table->unsignedInteger('payment_term_days')->default(30);
            $table->text('address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('npwp')->nullable();
            $table->unsignedInteger('payment_term_days')->default(30);
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('machines');
        Schema::dropIfExists('production_lines');
        Schema::dropIfExists('core_cell_factors');
        Schema::dropIfExists('material_rolls');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('units');
    }
};
