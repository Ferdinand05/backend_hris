<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmployeeScheduleRequest extends FormRequest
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
        $schedule = $this->currentSchedule();
        $creating = $schedule === null;

        $rules = [
            'notes' => ['sometimes', 'nullable', 'string'],
            'is_day_off' => $creating ? ['required', 'boolean'] : ['sometimes', 'boolean'],
            'is_wfh' => ['sometimes', 'boolean'],
            'shift_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('shifts', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
        ];

        if ($creating) {
            $rules['employee_id'] = [
                'required',
                'string',
                'uuid',
                Rule::exists('employees', 'uuid')->whereNull('deleted_at'),
            ];
            $rules['schedule_date'] = ['required', 'date'];
        }

        return $rules;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $schedule = $this->currentSchedule();
                $creating = $schedule === null;

                if ($creating && ! $validator->errors()->hasAny(['employee_id', 'schedule_date'])) {
                    $employee = Employee::query()->where('uuid', (string) $this->input('employee_id'))->first();
                    if ($employee && EmployeeSchedule::query()
                        ->where('employee_id', $employee->id)
                        ->whereDate('schedule_date', (string) $this->input('schedule_date'))
                        ->exists()) {
                        $validator->errors()->add('schedule_date', 'Jadwal untuk karyawan dan tanggal ini sudah ada.');
                    }
                }

                if ($validator->errors()->has('is_day_off')) {
                    return;
                }

                $isDayOff = $this->exists('is_day_off')
                    ? $this->boolean('is_day_off')
                    : (bool) $schedule?->is_day_off;

                if ($isDayOff) {
                    if ($this->exists('shift_id') && $this->input('shift_id') !== null) {
                        $validator->errors()->add('shift_id', 'Shift harus kosong jika hari libur.');
                    }

                    if ($this->exists('is_wfh') && ! $validator->errors()->has('is_wfh') && $this->boolean('is_wfh')) {
                        $validator->errors()->add('is_wfh', 'Status WFH harus false jika hari libur.');
                    }

                    return;
                }

                $shiftId = $this->exists('shift_id') ? $this->input('shift_id') : $schedule?->shift_id;

                if ($shiftId === null || $shiftId === '') {
                    $validator->errors()->add('shift_id', 'Shift aktif wajib dipilih jika bukan hari libur.');

                    return;
                }

                if (! $validator->errors()->has('shift_id')
                    && ! Shift::query()->whereKey($shiftId)->whereNull('deleted_at')->where('is_active', true)->exists()) {
                    $validator->errors()->add('shift_id', 'Shift aktif wajib dipilih jika bukan hari libur.');
                }
            },
        ];
    }

    private function currentSchedule(): ?EmployeeSchedule
    {
        $route = $this->route('employeeSchedule');

        if ($route instanceof EmployeeSchedule) {
            return $route;
        }

        return is_numeric($route) ? EmployeeSchedule::query()->find($route) : null;
    }
}
