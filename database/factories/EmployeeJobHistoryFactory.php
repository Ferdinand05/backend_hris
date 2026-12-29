<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeJobHistory>
 */
class EmployeeJobHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'change_type' => 'hire',
            'branch_id' => null,
            'department_id' => null,
            'position_id' => null,
            'manager_id' => null,
            'effective_date' => now()->toDateString(),
            'notes' => null,
            'created_by' => null,
        ];
    }
}
