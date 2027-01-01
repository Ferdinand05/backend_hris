<?php

namespace App\Http\Requests\Ess;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ClockInRequest extends FormRequest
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
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'selfie' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['latitude', 'longitude'])) {
                    return;
                }

                $hasLatitude = $this->input('latitude') !== null && $this->input('latitude') !== '';
                $hasLongitude = $this->input('longitude') !== null && $this->input('longitude') !== '';

                if ($hasLatitude !== $hasLongitude) {
                    $validator->errors()->add(
                        $hasLatitude ? 'longitude' : 'latitude',
                        'Latitude dan longitude harus dikirim bersamaan.',
                    );
                }
            },
        ];
    }
}
