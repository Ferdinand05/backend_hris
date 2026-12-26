<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
                $table->string('period_code', 20)->unique(); // contoh: 2026-12
                $table->string('name'); // contoh: Payroll Desember 2026
                $table->date('start_date');
                $table->date('end_date');
                $table->date('payment_date')->nullable();
                $table->boolean('is_final_tax_period')->default(false); // true untuk Desember
                $table->string('status', 20)->default('draft')->index(); // draft, processing, reviewed, finalized, paid
                $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('finalized_at')->nullable();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_periods');
    }
};
