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
        Schema::create('payroll_item_details', function (Blueprint $table) {
            $table->id();
                $table->foreignId('payroll_item_id')->constrained('payroll_items')->cascadeOnDelete();
                $table->foreignId('salary_component_id')->nullable()->constrained('salary_components')->nullOnDelete();
                $table->string('component_code', 30);
                $table->string('component_name');
                $table->string('type', 20); // earning, deduction, tax, bpjs_employee, bpjs_company
                $table->decimal('amount', 15, 2)->default(0);
                $table->boolean('is_taxable')->default(false);
                $table->timestamps();
                $table->index(['payroll_item_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_item_details');
    }
};
