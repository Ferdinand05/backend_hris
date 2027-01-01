<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeSchedule>
 */
class EmployeeScheduleFactory extends Factory
{
    protected $model = EmployeeSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'shift_id' => Shift::factory(),
            'schedule_date' => now()->addDay()->toDateString(),
            'is_day_off' => false,
            'is_wfh' => false,
            'notes' => null,
        ];
    }

    public function dayOff(): static
    {
        return $this->state(fn (): array => [
            'shift_id' => null,
            'is_day_off' => true,
            'is_wfh' => false,
        ]);
    }

    public function wfh(): static
    {
        return $this->state(fn (): array => [
            'is_wfh' => true,
        ]);
    }
}
