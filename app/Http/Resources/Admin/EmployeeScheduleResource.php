<?php

namespace App\Http\Resources\Admin;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeSchedule
 */
class EmployeeScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee->uuid,
            'employee' => $this->whenLoaded('employee', fn (Employee $employee): array => [
                'id' => $employee->uuid,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
            ]),
            'shift_id' => $this->shift_id,
            'shift' => $this->whenLoaded('shift', fn (?Shift $shift): ?array => $shift ? [
                'id' => $shift->id,
                'code' => $shift->code,
                'name' => $shift->name,
                'clock_in_time' => $shift->clock_in_time,
                'clock_out_time' => $shift->clock_out_time,
                'is_overnight' => $shift->is_overnight,
                'is_active' => $shift->is_active,
            ] : null),
            'schedule_date' => $this->schedule_date->toDateString(),
            'is_day_off' => $this->is_day_off,
            'is_wfh' => $this->is_wfh,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
