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
        Schema::create('tax_ter_brackets', function (Blueprint $table) {
            $table->id();
                $table->string('ter_category', 5)->index(); // A, B, C
                $table->decimal('min_gross', 15, 2);
                $table->decimal('max_gross', 15, 2)->nullable(); // null untuk batas atas tak hingga
                $table->decimal('rate_percent', 5, 2); // contoh: 1.50 = 1.5%
                $table->unsignedSmallInteger('effective_year')->default(2024)->index();
                $table->timestamps();

                $table->index(['ter_category', 'effective_year', 'min_gross']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_ter_brackets');
    }
};
