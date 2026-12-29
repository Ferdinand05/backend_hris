<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in(['super_admin', 'hr_admin', 'employee'])],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'employee_id' => ['sometimes', 'nullable', 'bail', 'uuid', Rule::exists('employees', 'uuid')->whereNull('deleted_at')],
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
                if ($validator->errors()->has('employee_id')) {
                    return;
                }

                $employeeUuid = $this->input('employee_id');
                if ($employeeUuid === null || $employeeUuid === '') {
                    return;
                }

                $employee = Employee::query()->where('uuid', $employeeUuid)->first();

                if ($employee && $employee->user_id !== null) {
                    $validator->errors()->add('employee_id', 'Karyawan yang dipilih sudah tertaut ke akun lain.');
                }
            },
        ];
    }

    /**
     * Resolve the employee UUID to its internal numeric ID before persistence.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        if ($key === null && is_array($data) && ! empty($data['employee_id'])) {
            $data['employee_id'] = Employee::query()
                ->where('uuid', $data['employee_id'])
                ->value('id');
        }

        return $data;
    }
}
