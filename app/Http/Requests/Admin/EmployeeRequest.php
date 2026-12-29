<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmployeeRequest extends FormRequest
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
        $employee = $this->currentEmployee();
        $required = $employee ? ['sometimes', 'required'] : ['required'];

        $employeeNumberUnique = Rule::unique('employees', 'employee_number');
        $nikUnique = Rule::unique('employees', 'nik');

        if ($employee) {
            $employeeNumberUnique->ignore($employee);
            $nikUnique->ignore($employee);
        }

        return [
            'employee_number' => [...$required, 'string', 'max:30', $employeeNumberUnique],
            'full_name' => [...$required, 'string', 'max:255'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nik' => ['sometimes', 'nullable', 'string', 'max:20', $nikUnique],
            'npwp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'bpjs_kesehatan_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'bpjs_ketenagakerjaan_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['male', 'female'])],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birth_date' => ['sometimes', 'nullable', 'date'],
            'marital_status' => ['sometimes', 'nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'ptkp_status' => ['sometimes', 'required', 'string', Rule::in(['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:25'],
            'personal_email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string'],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['sometimes', 'nullable', 'string', 'max:25'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_account_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'bank_account_holder' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')],
            'position_id' => ['sometimes', 'nullable', 'integer', Rule::exists('positions', 'id')],
            'manager_id' => ['sometimes', 'nullable', 'bail', 'uuid', Rule::exists('employees', 'uuid')->whereNull('deleted_at')],
            'employment_status' => ['sometimes', 'required', 'string', Rule::in(['permanent', 'contract', 'probation', 'internship', 'resigned'])],
            'join_date' => [...$required, 'date'],
            'resign_date' => ['sometimes', 'nullable', 'date'],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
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
                $this->validateDates($validator, $employee);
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

            return;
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

    private function validateDates(Validator $validator, ?Employee $employee): void
    {
        if ($validator->errors()->hasAny(['join_date', 'resign_date'])) {
            return;
        }

        $joinDate = $this->exists('join_date') ? $this->input('join_date') : $employee?->join_date?->toDateString();
        $resignDate = $this->exists('resign_date') ? $this->input('resign_date') : $employee?->resign_date?->toDateString();

        if ($joinDate && $resignDate && Carbon::parse($resignDate)->lt(Carbon::parse($joinDate))) {
            $validator->errors()->add('resign_date', 'Tanggal resign tidak boleh sebelum tanggal bergabung.');
        }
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
