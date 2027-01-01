<?php

namespace Database\Factories;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    protected $model = Attendance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'shift_id' => null,
            'date' => now()->toDateString(),
            'scheduled_clock_in' => null,
            'scheduled_clock_out' => null,
            'clock_in_at' => null,
            'clock_out_at' => null,
            'status' => AttendanceStatus::Present->value,
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
            'work_minutes' => 0,
            'source' => AttendanceSource::Web->value,
            'notes' => null,
        ];
    }
}
