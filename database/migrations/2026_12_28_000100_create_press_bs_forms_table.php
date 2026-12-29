<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form Press BS — dokumen pengisian manual operator (bukan turunan laporan
 * produksi). Menyimpan daftar bobot tiap bal supaya halaman Laporan Press BS
 * dan cetakan Form Press BS memakai angka yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_bs_forms', function (Blueprint $table) {
            $table->id();
            $table->date('log_date');
            $table->enum('shift', ['SHIFT_1', 'SHIFT_2', 'SHIFT_3'])->default('SHIFT_1');
            $table->string('machine_name');
            $table->string('operator_name');
            $table->json('ball_weights');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['log_date', 'shift']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('press_bs_forms');
    }
};
