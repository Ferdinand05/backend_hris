<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeScheduleService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{affected: int, start_date: string, end_date: string}
     */
    public function batch(Employee $employee, array $data): array
    {
        $shift = Shift::query()
            ->whereKey($data['shift_id'])
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->firstOrFail();

        $startDate = CarbonImmutable::parse((string) $data['start_date'])->startOfDay();
        $endDate = CarbonImmutable::parse((string) $data['end_date'])->startOfDay();
        $workDays = array_map('intval', $data['work_days'] ?? [1, 2, 3, 4, 5]);
        $isWfh = (bool) ($data['is_wfh'] ?? false);

        return DB::transaction(function () use ($employee, $shift, $startDate, $endDate, $workDays, $isWfh): array {
            $conflicts = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereDate('date', '>=', $startDate->toDateString())
                ->whereDate('date', '<=', $endDate->toDateString())
                ->orderBy('date')
                ->get(['date'])
                ->map(fn (Attendance $attendance): string => $attendance->date->toDateString())
                ->unique()
                ->values()
                ->all();

            if ($conflicts !== []) {
                throw ValidationException::withMessages([
                    'conflicts' => ['Tanggal berikut sudah memiliki data absensi: '.implode(', ', $conflicts).'.'],
                    'conflicting_dates' => $conflicts,
                ]);
            }

            $now = CarbonImmutable::now();
            $rows = [];

            for ($date = $startDate; $date->lte($endDate); $date = $date->addDay()) {
                $isWorkingDay = in_array($date->dayOfWeekIso, $workDays, true);

                $rows[] = [
                    'employee_id' => $employee->id,
                    'schedule_date' => $date->toDateString(),
                    'shift_id' => $isWorkingDay ? $shift->id : null,
                    'is_day_off' => ! $isWorkingDay,
                    'is_wfh' => $isWorkingDay ? $isWfh : false,
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            EmployeeSchedule::query()->upsert(
                $rows,
                ['employee_id', 'schedule_date'],
                ['shift_id', 'is_day_off', 'is_wfh', 'updated_at'],
            );

            return [
                'affected' => count($rows),
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ];
        });
    }
}
