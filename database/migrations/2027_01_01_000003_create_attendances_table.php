<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->constrained('employees')
                ->cascadeOnDelete();

            $table->foreignId('shift_id')
                ->nullable()
                ->constrained('shifts')
                ->nullOnDelete();

            $table->date('date');

            // Snapshot jadwal saat absen
            $table->timestamp('scheduled_clock_in')->nullable();
            $table->timestamp('scheduled_clock_out')->nullable();

            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();

            $table->string('status', 20)->default(AttendanceStatus::Present->value);

            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('early_leave_minutes')->default(0);
            $table->unsignedInteger('work_minutes')->default(0);

            $table->string('source', 20)->default(AttendanceSource::Web->value);
            $table->text('notes')->nullable();

            // Lokasi, radius, & IP
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->unsignedInteger('clock_in_distance_meters')->nullable();
            $table->ipAddress('clock_in_ip')->nullable();
            $table->string('clock_in_photo_path')->nullable();

            $table->decimal('clock_out_latitude', 10, 7)->nullable();
            $table->decimal('clock_out_longitude', 10, 7)->nullable();
            $table->unsignedInteger('clock_out_distance_meters')->nullable();
            $table->ipAddress('clock_out_ip')->nullable();
            $table->string('clock_out_photo_path')->nullable();

            // Audit koreksi manual HR
            $table->foreignId('corrected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('corrected_at')->nullable();

            $table->timestamps();

            $table->unique(['employee_id', 'date']);
            $table->index(['date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
