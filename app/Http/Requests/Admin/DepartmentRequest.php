<?php

namespace App\Http\Requests\Admin;

use App\Models\Department;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DepartmentRequest extends FormRequest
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
        $department = $this->currentDepartment();
        $required = $department ? ['sometimes', 'required'] : ['required'];

        $codeUnique = Rule::unique('departments', 'code');
        if ($department) {
            $codeUnique->ignore($department);
        }

        return [
            'code' => [...$required, 'string', 'max:20', $codeUnique],
            'name' => [...$required, 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')],
            'is_active' => ['sometimes', 'required', 'boolean'],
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
                if ($validator->errors()->has('parent_id')) {
                    return;
                }

                $parentId = $this->input('parent_id');
                if ($parentId === null || $parentId === '') {
                    return;
                }

                $department = $this->currentDepartment();
                if (! $department) {
                    return;
                }

                $parentId = (int) $parentId;

                if ($parentId === $department->id) {
                    $validator->errors()->add('parent_id', 'Departemen tidak dapat menjadi induk bagi dirinya sendiri.');

                    return;
                }

                $visited = [];
                $currentParentId = $parentId;

                while ($currentParentId !== null && ! isset($visited[$currentParentId])) {
                    $visited[$currentParentId] = true;

                    if ($currentParentId === $department->id) {
                        $validator->errors()->add('parent_id', 'Departemen tidak boleh menjadi induk dari turunannya sendiri.');

                        return;
                    }

                    $nextParentId = Department::query()->whereKey($currentParentId)->value('parent_id');
                    $currentParentId = $nextParentId !== null ? (int) $nextParentId : null;
                }
            },
        ];
    }

    private function currentDepartment(): ?Department
    {
        $department = $this->route('department');

        if ($department instanceof Department) {
            return $department;
        }

        return is_numeric($department) ? Department::find($department) : null;
    }
}
