<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use Illuminate\Support\Facades\DB;

class EmployeeJobHistoryService
{
    /**
     * Record a job history entry as a snapshot and sync current employee master data.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Employee $employee, array $data, ?int $createdBy = null): EmployeeJobHistory
    {
        return DB::transaction(function () use ($employee, $data, $createdBy): EmployeeJobHistory {
            $history = $employee->jobHistories()->create([
                'change_type' => $data['change_type'],
                'branch_id' => array_key_exists('branch_id', $data) ? $data['branch_id'] : $employee->branch_id,
                'department_id' => array_key_exists('department_id', $data) ? $data['department_id'] : $employee->department_id,
                'position_id' => array_key_exists('position_id', $data) ? $data['position_id'] : $employee->position_id,
                'manager_id' => array_key_exists('manager_id', $data) ? $data['manager_id'] : $employee->manager_id,
                'effective_date' => $data['effective_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $createdBy,
            ]);

            $this->syncEmployeeFromLatestHistory($employee);

            return $history;
        });
    }

    /**
     * Correct notes or effective date, then resync current employee master data.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, EmployeeJobHistory $history, array $data): EmployeeJobHistory
    {
        return DB::transaction(function () use ($employee, $history, $data): EmployeeJobHistory {
            $history->update($data);

            $this->syncEmployeeFromLatestHistory($employee);

            return $history->refresh();
        });
    }

    private function syncEmployeeFromLatestHistory(Employee $employee): void
    {
        $latest = $employee->jobHistories()
            ->where('effective_date', '<=', now()->toDateString())
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        if ($latest === null) {
            return;
        }

        $employee->update([
            'branch_id' => $latest->branch_id,
            'department_id' => $latest->department_id,
            'position_id' => $latest->position_id,
            'manager_id' => $latest->manager_id,
        ]);
    }
}
