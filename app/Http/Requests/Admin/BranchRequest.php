<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BranchRequest extends FormRequest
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
        $branch = $this->currentBranch();
        $required = $branch ? ['sometimes', 'required'] : ['required'];

        $codeUnique = Rule::unique('branches', 'code');
        if ($branch) {
            $codeUnique->ignore($branch);
        }

        return [
            'code' => [...$required, 'string', 'max:20', $codeUnique],
            'name' => [...$required, 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'geofence_radius_meters' => ['sometimes', 'required', 'integer', 'min:10'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone', 'max:255'],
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
                if ($validator->errors()->hasAny(['latitude', 'longitude'])) {
                    return;
                }

                $branch = $this->currentBranch();
                $latitude = $this->exists('latitude') ? $this->input('latitude') : $branch?->latitude;
                $longitude = $this->exists('longitude') ? $this->input('longitude') : $branch?->longitude;

                $hasLatitude = $latitude !== null && $latitude !== '';
                $hasLongitude = $longitude !== null && $longitude !== '';

                if ($hasLatitude && ! $hasLongitude) {
                    $validator->errors()->add('longitude', 'Longitude wajib diisi jika latitude diisi.');
                }

                if ($hasLongitude && ! $hasLatitude) {
                    $validator->errors()->add('latitude', 'Latitude wajib diisi jika longitude diisi.');
                }
            },
        ];
    }

    private function currentBranch(): ?Branch
    {
        $branch = $this->route('branch');

        if ($branch instanceof Branch) {
            return $branch;
        }

        return is_numeric($branch) ? Branch::find($branch) : null;
    }
}
