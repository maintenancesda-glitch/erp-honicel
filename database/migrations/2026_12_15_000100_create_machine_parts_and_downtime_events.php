<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_line_id')->nullable()->constrained('production_lines')->nullOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('production_downtime_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_log_id')->constrained('production_logs')->cascadeOnDelete();
            $table->time('started_at')->nullable();
            $table->unsignedInteger('minutes')->default(0);
            $table->string('category', 80)->nullable();
            $table->foreignId('machine_part_id')->nullable()->constrained('machine_parts')->nullOnDelete();
            $table->text('cause_detail')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_downtime_events');
        Schema::dropIfExists('machine_parts');
    }
};
