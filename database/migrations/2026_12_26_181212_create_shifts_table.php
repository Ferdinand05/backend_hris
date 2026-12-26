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
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
                $table->string('code', 20)->unique();
                $table->string('name');
                $table->time('clock_in_time');
                $table->time('clock_out_time');
                $table->time('break_start_time')->nullable();
                $table->time('break_end_time')->nullable();
                $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
                $table->unsignedSmallInteger('early_leave_tolerance_minutes')->default(0);
                $table->boolean('is_overnight')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
