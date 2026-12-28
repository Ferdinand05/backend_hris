<?php

namespace Database\Factories;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'employee_number' => fake()->unique()->numerify('EMP-####'),
            'full_name' => fake()->name(),
            'nickname' => null,
            'nik' => null,
            'npwp' => null,
            'bpjs_kesehatan_number' => null,
            'bpjs_ketenagakerjaan_number' => null,
            'gender' => null,
            'birth_place' => null,
            'birth_date' => null,
            'marital_status' => null,
            'ptkp_status' => 'TK/0',
            'phone' => null,
            'personal_email' => null,
            'address' => null,
            'emergency_contact_name' => null,
            'emergency_contact_phone' => null,
            'bank_name' => null,
            'bank_account_number' => null,
            'bank_account_holder' => null,
            'branch_id' => null,
            'department_id' => null,
            'position_id' => null,
            'manager_id' => null,
            'employment_status' => 'permanent',
            'join_date' => now()->toDateString(),
            'resign_date' => null,
            'photo_path' => null,
        ];
    }
}
