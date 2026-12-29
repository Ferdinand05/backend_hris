<?php

namespace App\Http\Requests\Admin\EmployeeJobHistory;

use App\Enums\JobChangeType;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEmployeeJobHistoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'change_type' => ['required', Rule::enum(JobChangeType::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')],
            'position_id' => ['sometimes', 'nullable', 'integer', Rule::exists('positions', 'id')],
            'manager_id' => ['sometimes', 'nullable', 'bail', 'uuid', Rule::exists('employees', 'uuid')->whereNull('deleted_at')],
            'effective_date' => ['required', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $employee = $this->currentEmployee();

                $this->validatePositionDepartment($validator, $employee);
                $this->validateManager($validator, $employee);
            },
        ];
    }

    private function validatePositionDepartment(Validator $validator, ?Employee $employee): void
    {
        if ($validator->errors()->hasAny(['department_id', 'position_id'])) {
            return;
        }

        $positionId = $this->exists('position_id') ? $this->input('position_id') : $employee?->position_id;
        $departmentId = $this->exists('department_id') ? $this->input('department_id') : $employee?->department_id;

        if ($positionId === null || $positionId === '' || $departmentId === null || $departmentId === '') {
            return;
        }

        $positionDepartmentId = Position::query()->whereKey($positionId)->value('department_id');

        if ($positionDepartmentId === null || (int) $positionDepartmentId !== (int) $departmentId) {
            $validator->errors()->add('position_id', 'Posisi yang dipilih tidak termasuk dalam departemen yang dipilih.');
        }
    }

    private function validateManager(Validator $validator, ?Employee $employee): void
    {
        if ($validator->errors()->has('manager_id')) {
            return;
        }

        $managerId = $this->input('manager_id');

        if ($managerId === null || $managerId === '') {
            return;
        }

        if ($employee && is_string($managerId) && strcasecmp($managerId, $employee->uuid) === 0) {
            $validator->errors()->add('manager_id', 'Karyawan tidak dapat menjadi atasan bagi dirinya sendiri.');
        }
    }

    /**
     * Resolve the manager UUID to its internal numeric ID before persistence.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        if ($key === null && is_array($data) && ! empty($data['manager_id'])) {
            $data['manager_id'] = Employee::query()
                ->where('uuid', $data['manager_id'])
                ->value('id');
        }

        return $data;
    }

    private function currentEmployee(): ?Employee
    {
        $employee = $this->route('employee');

        if ($employee instanceof Employee) {
            return $employee;
        }

        return is_numeric($employee) ? Employee::find($employee) : null;
    }
}
