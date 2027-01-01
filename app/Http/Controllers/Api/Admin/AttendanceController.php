<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttendanceIndexRequest;
use App\Http\Requests\Admin\ManualAttendanceRequest;
use App\Http\Requests\Admin\UpdateAttendanceRequest;
use App\Http\Resources\Admin\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    /**
     * Daftar/rekap absensi terpaginasi dengan filter periode, status, dan organisasi.
     *
     * date_from/date_to menang atas month. Mengembalikan 200 atau 422 bila query tidak valid.
     */
    public function index(AttendanceIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = Attendance::query()
            ->with([
                'employee:id,uuid,employee_number,full_name,branch_id,department_id',
                'employee.branch:id,name',
                'employee.department:id,name',
                'shift',
                'corrector:id,name',
            ]);

        $hasExplicitRange = ! empty($filters['date_from']) || ! empty($filters['date_to']);

        if ($hasExplicitRange) {
            if (! empty($filters['date_from'])) {
                $query->whereDate('date', '>=', $filters['date_from']);
            }

            if (! empty($filters['date_to'])) {
                $query->whereDate('date', '<=', $filters['date_to']);
            }
        } elseif (! empty($filters['month'])) {
            $start = Carbon::createFromFormat('Y-m', $filters['month'])->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $filters['month'])->endOfMonth()->toDateString();
            $query->whereDate('date', '>=', $start)->whereDate('date', '<=', $end);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['branch_id'])) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('branch_id', $filters['branch_id']));
        }

        if (! empty($filters['department_id'])) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('department_id', $filters['department_id']));
        }

        if (! empty($filters['employee_id'])) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('uuid', $filters['employee_id']));
        }

        $attendances = $query
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return AttendanceResource::collection($attendances);
    }

    /**
     * Input absensi manual HR dengan notes wajib dan kalkulasi menit oleh server.
     *
     * Mengembalikan 201 atau 422 bila jadwal/validasi tidak memenuhi.
     */
    public function manual(ManualAttendanceRequest $request): AttendanceResource
    {
        $data = $request->validated();
        $employee = Employee::query()->where('uuid', $data['employee_id'])->firstOrFail();
        $attendance = $this->attendanceService->manual($employee, $data, $request->user()?->id);

        return new AttendanceResource($this->loadAttendance($attendance));
    }

    /**
     * Koreksi absensi oleh HR; field identitas/jadwal immutable dan menit dihitung ulang.
     *
     * Mengembalikan 200 atau 422 bila validasi silang status/waktu gagal.
     */
    public function update(UpdateAttendanceRequest $request, Attendance $attendance): AttendanceResource
    {
        $attendance = $this->attendanceService->correct($attendance, $request->validated(), $request->user()?->id);

        return new AttendanceResource($this->loadAttendance($attendance));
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
