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
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
                $table->string('code', 30)->unique();
                $table->string('name');
                $table->string('type', 20)->index(); // earning, deduction
                $table->string('calculation_type', 20)->default('fixed'); // fixed, daily, percentage, manual
                $table->boolean('is_taxable')->default(true);
                $table->boolean('is_bpjs_base')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_components');
    }
};
