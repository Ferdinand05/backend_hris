<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AttendanceService
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const PHOTO_DISK = 'r2';

    /**
     * @return array{
     *     date: string,
     *     attendance: Attendance|null,
     *     shift: Shift|null,
     *     scheduled_clock_in: CarbonImmutable|null,
     *     scheduled_clock_out: CarbonImmutable|null,
     *     is_wfh: bool,
     *     can_clock_in: bool,
     *     message: string|null
     * }
     */
    public function today(Employee $employee): array
    {
        $date = $this->todayDate();

        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $date)
            ->with(['employee.branch', 'employee.department', 'shift'])
            ->first();

        if (! $attendance) {
            $attendance = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereNotNull('clock_in_at')
                ->whereNull('clock_out_at')
                ->where('clock_in_at', '>=', $this->nowUtc()->subHours(24))
                ->orderByDesc('clock_in_at')
                ->orderByDesc('id')
                ->with(['employee.branch', 'employee.department', 'shift'])
                ->first();
        }

        if ($attendance) {
            $attendanceDate = $attendance->date->toDateString();
            $schedule = $this->findSchedule($employee, $attendanceDate);
            $shift = $attendance->shift ?? $schedule?->shift;

            $scheduledClockIn = $this->toUtcImmutable($attendance->scheduled_clock_in);
            $scheduledClockOut = $this->toUtcImmutable($attendance->scheduled_clock_out);

            if (($scheduledClockIn === null || $scheduledClockOut === null) && $schedule && $shift) {
                [$calculatedIn, $calculatedOut] = $this->scheduledTimes($schedule, $shift);
                $scheduledClockIn ??= $calculatedIn;
                $scheduledClockOut ??= $calculatedOut;
            }

            $isWfh = (bool) ($schedule?->is_wfh ?? false);

            return [
                'date' => $date,
                'attendance' => $attendance,
                'shift' => $shift,
                'scheduled_clock_in' => $scheduledClockIn,
                'scheduled_clock_out' => $scheduledClockOut,
                'is_wfh' => $isWfh,
                'can_clock_in' => false,
                'message' => $attendanceDate === $date
                    ? 'Absensi hari ini sudah tercatat.'
                    : 'Masih ada sesi absensi terbuka.',
            ];
        }

        $schedule = $this->findSchedule($employee, $date);
        $shift = $schedule?->shift;
        if ($schedule?->is_day_off) {
            $shift = null;
        }

        $scheduledClockIn = null;
        $scheduledClockOut = null;
        if ($schedule && $shift) {
            [$scheduledClockIn, $scheduledClockOut] = $this->scheduledTimes($schedule, $shift);
        }

        $isWfh = (bool) ($schedule?->is_wfh ?? false);
        $canClockIn = true;
        $message = null;

        if (! $schedule) {
            $canClockIn = false;
            $message = 'Jadwal shift belum diatur';
        } elseif ($schedule->is_day_off) {
            $canClockIn = false;
            $message = 'Hari libur / bukan hari kerja.';
        } elseif (! $shift || $shift->trashed() || ! $shift->is_active) {
            $canClockIn = false;
            $message = 'Shift tidak aktif.';
        } elseif (DB::table('holidays')->whereDate('holiday_date', $date)->exists()) {
            $canClockIn = false;
            $message = 'Hari libur.';
        }

        return [
            'date' => $date,
            'attendance' => null,
            'shift' => $shift,
            'scheduled_clock_in' => $scheduledClockIn,
            'scheduled_clock_out' => $scheduledClockOut,
            'is_wfh' => $isWfh,
            'can_clock_in' => $canClockIn,
            'message' => $message,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function clockIn(Employee $employee, array $data, UploadedFile $selfie, ?string $ip): Attendance
    {
        $date = $this->todayDate();
        $schedule = $this->findSchedule($employee, $date);

        if (! $schedule) {
            $this->fail('schedule', 'Jadwal shift belum diatur');
        }

        if ($schedule->is_day_off) {
            $this->fail('schedule', 'Hari libur / bukan hari kerja.');
        }

        $shift = $schedule->shift;
        if (! $shift || $shift->trashed() || ! $shift->is_active) {
            $this->fail('shift', 'Shift tidak aktif.');
        }

        if (DB::table('holidays')->whereDate('holiday_date', $date)->exists()) {
            $this->fail('date', 'Hari libur.');
        }

        if (Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $date)
            ->exists()) {
            $this->fail('date', 'Absensi hari ini sudah ada.');
        }

        if (Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', $this->nowUtc()->subHours(24))
            ->exists()) {
            $this->fail('attendance', 'Masih ada sesi absensi terbuka.');
        }

        $latitude = $this->nullableFloat($data['latitude'] ?? null);
        $longitude = $this->nullableFloat($data['longitude'] ?? null);

        if (! $schedule->is_wfh) {
            if ($latitude === null || $longitude === null) {
                $this->fail('latitude', 'Latitude dan longitude wajib diisi.');
            }

            $employee->loadMissing('branch');
            $branch = $employee->branch;
            if (! $branch || $branch->latitude === null || $branch->longitude === null) {
                $this->fail('latitude', 'Koordinat cabang belum diatur.');
            }

            $distance = $this->distanceMeters($branch->latitude, $branch->longitude, $latitude, $longitude);
            if ($distance > $branch->geofence_radius_meters) {
                $this->fail('latitude', 'Lokasi Anda berada di luar radius cabang.');
            }
        } else {
            $distance = $this->distanceToBranch($employee, $latitude, $longitude);
        }

        [$scheduledClockIn, $scheduledClockOut] = $this->scheduledTimes($schedule, $shift);
        $clockInAt = $this->nowUtc();
        [$status, $lateMinutes] = $this->calculateLate(
            $clockInAt,
            $scheduledClockIn,
            $shift->late_tolerance_minutes,
        );

        $photoPath = $this->storeSelfie($employee, $selfie);

        try {
            return Attendance::query()->create([
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'date' => $date,
                'scheduled_clock_in' => $scheduledClockIn,
                'scheduled_clock_out' => $scheduledClockOut,
                'clock_in_at' => $clockInAt,
                'status' => $status,
                'late_minutes' => $lateMinutes,
                'early_leave_minutes' => 0,
                'work_minutes' => 0,
                'source' => AttendanceSource::Web,
                'clock_in_latitude' => $latitude,
                'clock_in_longitude' => $longitude,
                'clock_in_distance_meters' => $distance,
                'clock_in_ip' => $ip,
                'clock_in_photo_path' => $photoPath,
            ]);
        } catch (Throwable $exception) {
            $this->deleteSelfie($photoPath);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function clockOut(Employee $employee, array $data, ?string $ip): Attendance
    {
        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', $this->nowUtc()->subHours(24))
            ->orderByDesc('clock_in_at')
            ->orderByDesc('id')
            ->first();

        if (! $attendance) {
            $this->fail('attendance', 'Tidak ada sesi absensi yang terbuka.');
        }

        $attendance->loadMissing('shift');

        $schedule = $this->findSchedule($employee, $attendance->date->toDateString());
        $isWfh = (bool) ($schedule?->is_wfh ?? false);
        $latitude = $this->nullableFloat($data['latitude'] ?? null);
        $longitude = $this->nullableFloat($data['longitude'] ?? null);

        if (! $isWfh && ($latitude === null || $longitude === null)) {
            $this->fail('latitude', 'Latitude dan longitude wajib diisi.');
        }

        $distance = $this->distanceToBranch($employee, $latitude, $longitude);

        $clockInAt = $this->toUtcImmutable($attendance->clock_in_at);
        $clockOutAt = $this->nowUtc();

        if (! $clockInAt || $clockOutAt->lte($clockInAt)) {
            $this->fail('clock_out_at', 'Waktu clock-out harus setelah clock-in.');
        }

        $shift = $attendance->shift;
        $scheduledClockOut = $this->toUtcImmutable($attendance->scheduled_clock_out);

        $earlyLeaveMinutes = $this->calculateEarlyLeave(
            $clockOutAt,
            $scheduledClockOut,
            $shift?->early_leave_tolerance_minutes ?? 0,
        );
        $workMinutes = $this->calculateWorkMinutes(
            $clockInAt,
            $clockOutAt,
            $shift?->break_minutes ?? 0,
        );

        $attendance->update([
            'clock_out_at' => $clockOutAt,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'work_minutes' => $workMinutes,
            'clock_out_latitude' => $latitude,
            'clock_out_longitude' => $longitude,
            'clock_out_distance_meters' => $distance,
            'clock_out_ip' => $ip,
        ]);

        return $attendance->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function manual(Employee $employee, array $data, ?int $actorId): Attendance
    {
        $date = $this->resolveDate((string) $data['date']);
        $schedule = $this->findSchedule($employee, $date);

        if (! $schedule || $schedule->is_day_off) {
            $this->fail('date', 'Jadwal shift belum diatur');
        }

        $shift = $schedule->shift;
        if (! $shift || $shift->trashed() || ! $shift->is_active) {
            $this->fail('shift_id', 'Shift tidak aktif.');
        }

        if (Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $date)
            ->exists()) {
            $this->fail('date', 'Absensi untuk karyawan dan tanggal ini sudah ada.');
        }

        [$scheduledClockIn, $scheduledClockOut] = $this->scheduledTimes($schedule, $shift);

        $clockIn = array_key_exists('clock_in_at', $data) && $data['clock_in_at'] !== null
            ? $this->parseDateTimeValue((string) $data['clock_in_at'])
            : null;
        $clockOut = array_key_exists('clock_out_at', $data) && $data['clock_out_at'] !== null
            ? $this->parseDateTimeValue((string) $data['clock_out_at'])
            : null;
        $statusInput = isset($data['status']) && $data['status'] !== null
            ? AttendanceStatus::from((string) $data['status'])
            : null;

        if ($clockOut && ! $clockIn) {
            $this->fail('clock_out_at', 'Clock out wajib memiliki clock in.');
        }

        if ($clockIn && $clockOut && $clockOut->lte($clockIn)) {
            $this->fail('clock_out_at', 'Waktu clock-out harus setelah clock-in.');
        }

        if ($clockIn) {
            if ($statusInput && ! $statusInput->isWorkingStatus()) {
                $this->fail('status', 'Status waktu harus present atau late.');
            }

            [$status, $lateMinutes] = $this->calculateLate(
                $clockIn,
                $scheduledClockIn,
                $shift->late_tolerance_minutes,
            );
            $earlyLeaveMinutes = $clockOut
                ? $this->calculateEarlyLeave($clockOut, $scheduledClockOut, $shift->early_leave_tolerance_minutes)
                : 0;
            $workMinutes = $clockOut
                ? $this->calculateWorkMinutes($clockIn, $clockOut, $shift->break_minutes)
                : 0;
        } else {
            if (! $statusInput) {
                $this->fail('status', 'Status wajib diisi jika clock in kosong.');
            }

            if ($statusInput->isWorkingStatus()) {
                $this->fail('status', 'Clock in wajib diisi untuk status present atau late.');
            }

            $status = $statusInput;
            $lateMinutes = 0;
            $earlyLeaveMinutes = 0;
            $workMinutes = 0;
        }

        return Attendance::query()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => $date,
            'scheduled_clock_in' => $scheduledClockIn,
            'scheduled_clock_out' => $scheduledClockOut,
            'clock_in_at' => $clockIn,
            'clock_out_at' => $clockOut,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'work_minutes' => $workMinutes,
            'source' => AttendanceSource::Manual,
            'notes' => $data['notes'],
            'corrected_by' => $actorId,
            'corrected_at' => $this->nowUtc(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function correct(Attendance $attendance, array $data, ?int $actorId): Attendance
    {
        $attendance->loadMissing('shift');

        $clockIn = array_key_exists('clock_in_at', $data)
            ? ($data['clock_in_at'] !== null ? $this->parseDateTimeValue((string) $data['clock_in_at']) : null)
            : $this->toUtcImmutable($attendance->clock_in_at);
        $clockOut = array_key_exists('clock_out_at', $data)
            ? ($data['clock_out_at'] !== null ? $this->parseDateTimeValue((string) $data['clock_out_at']) : null)
            : $this->toUtcImmutable($attendance->clock_out_at);

        $statusInput = array_key_exists('status', $data)
            ? AttendanceStatus::from((string) $data['status'])
            : null;

        if ($clockOut && ! $clockIn) {
            $this->fail('clock_out_at', 'Clock out wajib memiliki clock in.');
        }

        if ($clockIn && $clockOut && $clockOut->lte($clockIn)) {
            $this->fail('clock_out_at', 'Waktu clock-out harus setelah clock-in.');
        }

        $shift = $attendance->shift;
        $scheduledClockIn = $this->toUtcImmutable($attendance->scheduled_clock_in);
        $scheduledClockOut = $this->toUtcImmutable($attendance->scheduled_clock_out);

        if ($clockIn) {
            if ($statusInput && ! $statusInput->isWorkingStatus()) {
                $this->fail('status', 'Status waktu harus present atau late.');
            }

            [$status, $lateMinutes] = $this->calculateLate(
                $clockIn,
                $scheduledClockIn,
                $shift?->late_tolerance_minutes ?? 0,
            );
            $earlyLeaveMinutes = $clockOut
                ? $this->calculateEarlyLeave(
                    $clockOut,
                    $scheduledClockOut,
                    $shift?->early_leave_tolerance_minutes ?? 0,
                )
                : 0;
            $workMinutes = $clockOut
                ? $this->calculateWorkMinutes($clockIn, $clockOut, $shift?->break_minutes ?? 0)
                : 0;
        } else {
            $status = $statusInput ?? AttendanceStatus::from($attendance->status->value);

            if ($status->isWorkingStatus()) {
                $this->fail('status', 'Clock in wajib diisi untuk status present atau late.');
            }

            $lateMinutes = 0;
            $earlyLeaveMinutes = 0;
            $workMinutes = 0;
        }

        $attendance->update([
            'clock_in_at' => $clockIn,
            'clock_out_at' => $clockOut,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'work_minutes' => $workMinutes,
            'source' => AttendanceSource::Manual,
            'notes' => $data['notes'],
            'corrected_by' => $actorId,
            'corrected_at' => $this->nowUtc(),
        ]);

        return $attendance->refresh();
    }

    private function findSchedule(Employee $employee, string $date): ?EmployeeSchedule
    {
        return EmployeeSchedule::query()
            ->where('employee_id', $employee->id)
            ->whereDate('schedule_date', $date)
            ->with('shift')
            ->first();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function scheduledTimes(EmployeeSchedule $schedule, Shift $shift): array
    {
        $date = $schedule->schedule_date->toDateString();
        $clockIn = $this->localDateTime($date, $shift->clock_in_time);
        $clockOut = $this->localDateTime($date, $shift->clock_out_time);

        if ($shift->is_overnight) {
            $clockOut = $clockOut->addDay();
        }

        return [$clockIn->utc(), $clockOut->utc()];
    }

    private function localDateTime(string $date, string $time): CarbonImmutable
    {
        $normalizedTime = $this->normalizeTime($time);

        return CarbonImmutable::parse($date.' '.$normalizedTime, self::TIMEZONE);
    }

    private function normalizeTime(string $time): string
    {
        return substr_count($time, ':') === 1 ? $time.':00' : $time;
    }

    /**
     * @return array{0: AttendanceStatus, 1: int}
     */
    private function calculateLate(CarbonImmutable $clockInAt, ?CarbonImmutable $scheduledClockIn, int $toleranceMinutes): array
    {
        if (! $scheduledClockIn) {
            return [AttendanceStatus::Present, 0];
        }

        $difference = intdiv($clockInAt->getTimestamp() - $scheduledClockIn->getTimestamp(), 60);

        if ($difference > $toleranceMinutes) {
            return [AttendanceStatus::Late, $difference];
        }

        return [AttendanceStatus::Present, 0];
    }

    private function calculateEarlyLeave(CarbonImmutable $clockOutAt, ?CarbonImmutable $scheduledClockOut, int $toleranceMinutes): int
    {
        if (! $scheduledClockOut) {
            return 0;
        }

        $difference = intdiv($scheduledClockOut->getTimestamp() - $clockOutAt->getTimestamp(), 60);

        return $difference > $toleranceMinutes ? $difference : 0;
    }

    private function calculateWorkMinutes(CarbonImmutable $clockInAt, CarbonImmutable $clockOutAt, int $breakMinutes): int
    {
        $totalMinutes = intdiv($clockOutAt->getTimestamp() - $clockInAt->getTimestamp(), 60);

        return max(0, $totalMinutes - $breakMinutes);
    }

    private function distanceToBranch(Employee $employee, ?float $latitude, ?float $longitude): ?int
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $employee->loadMissing('branch');
        $branch = $employee->branch;

        if (! $branch || $branch->latitude === null || $branch->longitude === null) {
            return null;
        }

        return $this->distanceMeters($branch->latitude, $branch->longitude, $latitude, $longitude);
    }

    private function distanceMeters(float $originLatitude, float $originLongitude, float $targetLatitude, float $targetLongitude): int
    {
        $earthRadius = 6371000;
        $latDelta = deg2rad($targetLatitude - $originLatitude);
        $lonDelta = deg2rad($targetLongitude - $originLongitude);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($originLatitude)) * cos(deg2rad($targetLatitude)) * sin($lonDelta / 2) ** 2;

        return (int) round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    private function parseDateTimeValue(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::TIMEZONE)->utc();
    }

    private function resolveDate(string $value): string
    {
        return CarbonImmutable::parse($value, self::TIMEZONE)->setTimezone(self::TIMEZONE)->toDateString();
    }

    private function toUtcImmutable(?CarbonInterface $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::instance($value)->utc() : null;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }

    private function todayDate(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    private function nowUtc(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->utc();
    }

    private function storeSelfie(Employee $employee, UploadedFile $selfie): string
    {
        $path = $selfie->store("attendances/{$employee->uuid}", self::PHOTO_DISK);

        if ($path === false) {
            throw new RuntimeException('Gagal mengunggah selfie absensi.');
        }

        return $path;
    }

    private function deleteSelfie(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::PHOTO_DISK)->delete($path);
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
