<?php

namespace App\Http\Resources\Admin;

use App\Models\Attendance;
use App\Models\Shift;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *     date: string,
 *     attendance: Attendance|null,
 *     shift: Shift|null,
 *     scheduled_clock_in: CarbonImmutable|null,
 *     scheduled_clock_out: CarbonImmutable|null,
 *     is_wfh: bool,
 *     can_clock_in: bool,
 *     message: string|null
 * } $resource
 */
class TodayAttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attendance = $this->resource['attendance'];
        $shift = $this->resource['shift'];

        return [
            'date' => $this->resource['date'],
            'attendance' => $attendance ? new AttendanceResource($attendance) : null,
            'shift' => $shift ? [
                'id' => $shift->id,
                'code' => $shift->code,
                'name' => $shift->name,
                'clock_in_time' => $shift->clock_in_time,
                'clock_out_time' => $shift->clock_out_time,
            ] : null,
            'scheduled_clock_in' => $this->localDateTime($this->resource['scheduled_clock_in']),
            'scheduled_clock_out' => $this->localDateTime($this->resource['scheduled_clock_out']),
            'is_wfh' => (bool) $this->resource['is_wfh'],
            'can_clock_in' => (bool) $this->resource['can_clock_in'],
            'message' => $this->resource['message'],
        ];
    }

    private function localDateTime(?CarbonInterface $value): ?string
    {
        return $value
            ? CarbonImmutable::instance($value)->setTimezone(AttendanceService::TIMEZONE)->toIso8601String()
            : null;
    }
}
