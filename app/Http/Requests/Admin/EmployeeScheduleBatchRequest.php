<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeScheduleBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_id' => [
                'required',
                'string',
                'uuid',
                Rule::exists('employees', 'uuid')->whereNull('deleted_at'),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'shift_id' => [
                'required',
                'integer',
                Rule::exists('shifts', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'work_days' => ['sometimes', 'array', 'min:1'],
            'work_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'is_wfh' => ['sometimes', 'boolean'],
        ];
    }
}
