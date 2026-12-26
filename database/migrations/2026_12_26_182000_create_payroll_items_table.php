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
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
                $table->foreignId('payroll_period_id')->constrained('payroll_periods')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
                $table->string('ptkp_status', 10)->nullable();
                $table->string('ter_category', 5)->nullable();

                $table->decimal('basic_salary', 15, 2)->default(0);
                $table->decimal('total_earnings', 15, 2)->default(0);
                $table->decimal('total_deductions', 15, 2)->default(0);
                $table->decimal('gross_income', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0); // PPh 21
                $table->decimal('bpjs_employee_total', 15, 2)->default(0);
                $table->decimal('bpjs_company_total', 15, 2)->default(0);
                $table->decimal('net_salary', 15, 2)->default(0); // Take Home Pay

                $table->unsignedSmallInteger('present_days')->default(0);
                $table->unsignedSmallInteger('absent_days')->default(0);
                $table->unsignedSmallInteger('late_minutes')->default(0);
                $table->unsignedSmallInteger('overtime_minutes')->default(0);

                $table->string('status', 20)->default('draft')->index(); // draft, finalized, paid
                $table->string('payslip_path')->nullable();
                $table->timestamps();

                $table->unique(['payroll_period_id', 'employee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
    }
};
