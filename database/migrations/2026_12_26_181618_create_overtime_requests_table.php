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
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->date('overtime_date')->index();
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedSmallInteger('duration_minutes');
                $table->unsignedSmallInteger('approved_minutes')->nullable();
                $table->string('overtime_type', 20)->default('workday'); // workday, weekend, holiday
                $table->text('reason');
                $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected, cancelled
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
    }
};
