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
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
                $table->string('code', 20)->unique();
                $table->string('name');
                $table->unsignedSmallInteger('default_quota')->default(0); // hari per tahun
                $table->boolean('is_paid')->default(true);
                $table->boolean('requires_attachment')->default(false); // mis. surat dokter untuk sakit
                $table->boolean('deducts_balance')->default(true);
                $table->boolean('is_carry_forward')->default(false);
                $table->unsignedSmallInteger('max_carry_forward_days')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_types');
    }
};
