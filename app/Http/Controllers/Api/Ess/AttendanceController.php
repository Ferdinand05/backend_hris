<?php

namespace App\Http\Controllers\Api\Ess;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ess\ClockInRequest;
use App\Http\Requests\Ess\ClockOutRequest;
use App\Http\Resources\Admin\AttendanceResource;
use App\Http\Resources\Admin\TodayAttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    /**
     * Status absensi user login hari ini untuk widget dashboard.
     *
     * Mengembalikan 200 dengan attendance null + info jadwal, atau fallback open session 24 jam.
     */
    public function today(Request $request): TodayAttendanceResource
    {
        $employee = $this->resolveEmployee($request);

        return new TodayAttendanceResource($this->attendanceService->today($employee));
    }

    /**
     * Clock-in ESS dengan selfie wajib dan validasi radius Haversine untuk jadwal WFO.
     *
     * Mengembalikan 201 atau 422 bila jadwal/radius/open session tidak memenuhi.
     */
    public function clockIn(ClockInRequest $request): AttendanceResource
    {
        $employee = $this->resolveEmployee($request);
        $data = $request->validated();
        /** @var UploadedFile $selfie */
        $selfie = $request->file('selfie');
        unset($data['selfie']);

        $attendance = $this->attendanceService->clockIn($employee, $data, $selfie, $request->ip());

        return new AttendanceResource($this->loadAttendance($attendance));
    }

    /**
     * Clock-out ESS dari sesi terbuka terbaru dalam 24 jam.
     *
     * Tanpa selfie dan tanpa validasi radius. Mengembalikan 200 atau 422 bila tidak ada sesi terbuka.
     */
    public function clockOut(ClockOutRequest $request): AttendanceResource
    {
        $employee = $this->resolveEmployee($request);
        $attendance = $this->attendanceService->clockOut($employee, $request->validated(), $request->ip());

        return new AttendanceResource($this->loadAttendance($attendance));
    }

    private function resolveEmployee(Request $request): Employee
    {
        $employee = $request->user()?->employee;

        if (! $employee) {
            abort(422, 'Akun belum terhubung dengan data karyawan.');
        }

        $employee->loadMissing('branch');

        return $employee;
    }

    private function loadAttendance(Attendance $attendance): Attendance
    {
        return $attendance->load([
            'employee.branch',
            'employee.department',
            'shift',
            'corrector',
        ]);
    }
}
