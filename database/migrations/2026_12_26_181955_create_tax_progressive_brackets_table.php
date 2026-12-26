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
        Schema::create('tax_progressive_brackets', function (Blueprint $table) {
            $table->id();
                $table->decimal('min_pkp', 15, 2);
                $table->decimal('max_pkp', 15, 2)->nullable();
                $table->decimal('rate_percent', 5, 2); // contoh: 5.00, 15.00, 25.00, 30.00, 35.00
                $table->unsignedSmallInteger('effective_year')->default(2022)->index();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_progressive_brackets');
    }
};
