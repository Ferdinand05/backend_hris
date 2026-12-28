<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('password') && $this->input('password') === '') {
            $this->merge(['password' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->currentUser();

        $emailUnique = Rule::unique('users', 'email');
        if ($user) {
            $emailUnique->ignore($user);
        }

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', $emailUnique],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'role' => ['sometimes', 'required', 'string', Rule::in(['super_admin', 'hr_admin', 'employee'])],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'employee_id' => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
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
                $this->validateEmployeeLink($validator);
                $this->validateSelfDeactivation($validator);
            },
        ];
    }

    private function validateEmployeeLink(Validator $validator): void
    {
        if ($validator->errors()->has('employee_id')) {
            return;
        }

        $employeeId = $this->input('employee_id');
        if ($employeeId === null || $employeeId === '') {
            return;
        }

        $user = $this->currentUser();
        $employee = Employee::query()->find($employeeId);

        if ($employee && $employee->user_id !== null && (int) $employee->user_id !== (int) $user?->id) {
            $validator->errors()->add('employee_id', 'Karyawan yang dipilih sudah tertaut ke akun lain.');
        }
    }

    private function validateSelfDeactivation(Validator $validator): void
    {
        if ($validator->errors()->has('is_active') || ! $this->exists('is_active')) {
            return;
        }

        $user = $this->currentUser();
        $actor = $this->user();

        if ($user && $actor && $actor->id === $user->id && ! $this->boolean('is_active')) {
            $validator->errors()->add('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }
    }

    private function currentUser(): ?User
    {
        $user = $this->route('user');

        if ($user instanceof User) {
            return $user;
        }

        return is_numeric($user) ? User::find($user) : null;
    }
}
