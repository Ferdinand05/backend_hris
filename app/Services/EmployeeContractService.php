<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Models\Employee;
use App\Models\EmployeeContract;
use Illuminate\Support\Facades\DB;

class EmployeeContractService
{
    /**
     * Create a contract and synchronize active-contract state for the employee.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Employee $employee, array $data): EmployeeContract
    {
        return DB::transaction(function () use ($employee, $data): EmployeeContract {
            $data['status'] ??= ContractStatus::Active->value;

            $contract = $employee->contracts()->create($data);
            $this->syncActiveContract($employee, $contract);

            return $contract->refresh();
        });
    }

    /**
     * Update a contract and synchronize active-contract state for the employee.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, EmployeeContract $contract, array $data): EmployeeContract
    {
        return DB::transaction(function () use ($employee, $contract, $data): EmployeeContract {
            $contract->update($data);
            $contract->refresh();

            $this->syncActiveContract($employee, $contract);

            return $contract;
        });
    }

    private function syncActiveContract(Employee $employee, EmployeeContract $contract): void
    {
        if ($contract->status !== ContractStatus::Active) {
            return;
        }

        $employee->contracts()
            ->whereKeyNot($contract->getKey())
            ->where('status', ContractStatus::Active->value)
            ->update([
                'status' => ContractStatus::Renewed->value,
                'updated_at' => now(),
            ]);

        $employee->update([
            'employment_status' => $contract->contract_type->employmentStatus(),
        ]);
    }
}
