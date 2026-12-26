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
        Schema::create('bpjs_configs', function (Blueprint $table) {
            $table->id();
                $table->string('program_code', 30)->unique(); // BPJS_KES, JHT, JP, JKK, JKM
                $table->string('program_name');
                $table->decimal('company_rate_percent', 5, 2)->default(0);
                $table->decimal('employee_rate_percent', 5, 2)->default(0);
                $table->decimal('salary_cap', 15, 2)->nullable(); // null jika tidak ada batas atas
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bpjs_configs');
    }
};
