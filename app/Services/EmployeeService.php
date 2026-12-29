<?php

namespace App\Services;

use App\Enums\JobChangeType;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;

class EmployeeService
{
    /**
     * Create an employee and insert the initial hire job history row.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Employee
    {
        return DB::transaction(function () use ($data): Employee {
            $employee = Employee::query()->create($data);

            $employee->jobHistories()->create([
                'change_type' => JobChangeType::Hire,
                'branch_id' => $employee->branch_id,
                'department_id' => $employee->department_id,
                'position_id' => $employee->position_id,
                'manager_id' => $employee->manager_id,
                'effective_date' => $employee->join_date,
                'notes' => null,
                'created_by' => auth()->id(),
            ]);

            return $employee;
        });
    }
}
