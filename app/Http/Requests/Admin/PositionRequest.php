<?php

namespace App\Http\Requests\Admin;

use App\Models\Position;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PositionRequest extends FormRequest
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
        $position = $this->currentPosition();
        $required = $position ? ['sometimes', 'required'] : ['required'];

        $codeUnique = Rule::unique('positions', 'code');
        if ($position) {
            $codeUnique->ignore($position);
        }

        return [
            'code' => [...$required, 'string', 'max:20', $codeUnique],
            'name' => [...$required, 'string', 'max:255'],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')],
            'level' => ['sometimes', 'required', 'integer', 'min:1', 'max:65535'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    private function currentPosition(): ?Position
    {
        $position = $this->route('position');

        if ($position instanceof Position) {
            return $position;
        }

        return is_numeric($position) ? Position::find($position) : null;
    }
}
