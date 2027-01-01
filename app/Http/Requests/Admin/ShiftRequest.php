<?php

namespace App\Http\Requests\Admin;

use App\Models\Shift;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftRequest extends FormRequest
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
        $shift = $this->currentShift();
        $required = $shift ? ['sometimes', 'required'] : ['required'];
        $codeUnique = Rule::unique('shifts', 'code');
        if ($shift) {
            $codeUnique->ignore($shift);
        }

        $timeRule = ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

        return [
            'code' => [...$required, 'string', 'max:20', $codeUnique],
            'name' => [...$required, 'string', 'max:255'],
            'clock_in_time' => [...$required, ...$timeRule],
            'clock_out_time' => [...$required, ...$timeRule],
            'break_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:65535'],
            'late_tolerance_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:65535'],
            'early_leave_tolerance_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function currentShift(): ?Shift
    {
        $route = $this->route('shift');

        if ($route instanceof Shift) {
            return $route;
        }

        return is_numeric($route) ? Shift::query()->find($route) : null;
    }
}
