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
        Schema::create('tax_ptkp_rules', function (Blueprint $table) {
            $table->id();
                $table->string('ptkp_status', 10)->unique(); // TK/0, K/0, K/1, K/2, K/3, dll.
                $table->decimal('annual_amount', 15, 2);
                $table->string('ter_category', 5)->index(); // A, B, C
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_ptkp_rules');
    }
};
