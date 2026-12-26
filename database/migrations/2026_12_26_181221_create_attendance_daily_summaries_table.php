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
        Schema::create('attendance_daily_summaries', function (Blueprint $table) {
            $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
                $table->date('attendance_date')->index();
                $table->timestamp('first_clock_in')->nullable();
                $table->timestamp('last_clock_out')->nullable();
                $table->unsignedSmallInteger('work_minutes')->default(0);
                $table->unsignedSmallInteger('late_minutes')->default(0);
                $table->unsignedSmallInteger('early_leave_minutes')->default(0);
                $table->unsignedSmallInteger('overtime_minutes')->default(0);
                $table->string('status', 30)->default('present')->index(); // present, late, absent, leave, holiday, day_off, incomplete
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['employee_id', 'attendance_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_daily_summaries');
    }
};
