<?php

namespace App\Http\Resources\Admin;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee->uuid,
            'employee' => $this->whenLoaded('employee', function (Employee $employee): array {
                $branch = $employee->relationLoaded('branch') ? $employee->branch : null;
                $department = $employee->relationLoaded('department') ? $employee->department : null;

                return [
                    'id' => $employee->uuid,
                    'employee_number' => $employee->employee_number,
                    'full_name' => $employee->full_name,
                    'branch' => $branch ? [
                        'id' => $branch->id,
                        'name' => $branch->name,
                    ] : null,
                    'department' => $department ? [
                        'id' => $department->id,
                        'name' => $department->name,
                    ] : null,
                ];
            }),
            'shift_id' => $this->shift_id,
            'shift' => $this->whenLoaded('shift', fn (?Shift $shift): ?array => $shift ? [
                'id' => $shift->id,
                'code' => $shift->code,
                'name' => $shift->name,
                'clock_in_time' => $shift->clock_in_time,
                'clock_out_time' => $shift->clock_out_time,
                'is_overnight' => $shift->is_overnight,
            ] : null),
            'date' => $this->date->toDateString(),
            'scheduled_clock_in' => $this->localDateTime($this->scheduled_clock_in),
            'scheduled_clock_out' => $this->localDateTime($this->scheduled_clock_out),
            'clock_in_at' => $this->localDateTime($this->clock_in_at),
            'clock_out_at' => $this->localDateTime($this->clock_out_at),
            'status' => $this->status->value,
            'late_minutes' => $this->late_minutes,
            'early_leave_minutes' => $this->early_leave_minutes,
            'work_minutes' => $this->work_minutes,
            'source' => $this->source->value,
            'notes' => $this->notes,
            'clock_in_latitude' => $this->clock_in_latitude,
            'clock_in_longitude' => $this->clock_in_longitude,
            'clock_in_distance_meters' => $this->clock_in_distance_meters,
            'clock_in_ip' => $this->clock_in_ip,
            'clock_in_photo_path' => $this->clock_in_photo_path,
            'clock_out_latitude' => $this->clock_out_latitude,
            'clock_out_longitude' => $this->clock_out_longitude,
            'clock_out_distance_meters' => $this->clock_out_distance_meters,
            'clock_out_ip' => $this->clock_out_ip,
            'clock_out_photo_path' => $this->clock_out_photo_path,
            'corrected_by' => $this->corrected_by,
            'corrector' => $this->whenLoaded('corrector', fn (?User $user): ?array => $user ? [
                'id' => $user->id,
                'name' => $user->name,
            ] : null),
            'corrected_at' => $this->localDateTime($this->corrected_at),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function localDateTime(?CarbonInterface $value): ?string
    {
        return $value
            ? CarbonImmutable::instance($value)->setTimezone(AttendanceService::TIMEZONE)->toIso8601String()
            : null;
    }
}
