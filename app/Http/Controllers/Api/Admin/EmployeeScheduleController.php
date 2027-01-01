<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeScheduleBatchRequest;
use App\Http\Requests\Admin\EmployeeScheduleIndexRequest;
use App\Http\Requests\Admin\EmployeeScheduleRequest;
use App\Http\Resources\Admin\EmployeeScheduleResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Services\EmployeeScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class EmployeeScheduleController extends Controller
{
    public function __construct(private readonly EmployeeScheduleService $employeeScheduleService) {}

    /**
     * Daftar jadwal karyawan terpaginasi dengan filter tanggal dan karyawan.
     *
     * Mengembalikan 200 dengan koleksi jadwal, atau 422 bila query tidak valid.
     */
    public function index(EmployeeScheduleIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = EmployeeSchedule::query()
            ->with(['employee:id,uuid,employee_number,full_name', 'shift']);

        if (! empty($filters['employee_id'])) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('uuid', $filters['employee_id']));
        }

        if (! empty($filters['date'])) {
            $query->whereDate('schedule_date', $filters['date']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('schedule_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('schedule_date', '<=', $filters['date_to']);
        }

        if (array_key_exists('shift_id', $filters) && $filters['shift_id'] !== null) {
            $query->where('shift_id', $filters['shift_id']);
        }

        if (array_key_exists('is_day_off', $filters)) {
            $query->where('is_day_off', $request->boolean('is_day_off'));
        }

        $schedules = $query
            ->orderByDesc('schedule_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return EmployeeScheduleResource::collection($schedules);
    }

    /**
     * Buat jadwal satu tanggal untuk karyawan.
     *
     * Mengembalikan 201 atau 422 bila validasi gagal atau jadwal sudah ada.
     */
    public function store(EmployeeScheduleRequest $request): EmployeeScheduleResource
    {
        $data = $request->validated();
        $employee = Employee::query()->where('uuid', $data['employee_id'])->firstOrFail();
        $data['employee_id'] = $employee->id;

        if ($data['is_day_off']) {
            $data['shift_id'] = null;
            $data['is_wfh'] = false;
        } else {
            $data['is_wfh'] = $data['is_wfh'] ?? false;
        }

        $schedule = EmployeeSchedule::query()->create($data);

        return new EmployeeScheduleResource($this->loadSchedule($schedule));
    }

    /**
     * Perbarui jadwal harian; employee_id dan schedule_date immutable.
     *
     * Mengembalikan 200, atau 422 bila validasi gagal / tanggal sudah punya absensi.
     */
    public function update(EmployeeScheduleRequest $request, EmployeeSchedule $employeeSchedule): EmployeeScheduleResource
    {
        $this->ensureNoAttendance($employeeSchedule);

        $data = $request->validated();
        $isDayOff = $data['is_day_off'] ?? $employeeSchedule->is_day_off;
        $data['is_day_off'] = $isDayOff;

        if ($isDayOff) {
            $data['shift_id'] = null;
            $data['is_wfh'] = false;
        } else {
            $data['shift_id'] = $data['shift_id'] ?? $employeeSchedule->shift_id;
            $data['is_wfh'] = $data['is_wfh'] ?? $employeeSchedule->is_wfh;
        }

        $employeeSchedule->update($data);

        return new EmployeeScheduleResource($this->loadSchedule($employeeSchedule));
    }

    /**
     * Hapus jadwal harian bila belum ada absensi pada tanggal tersebut.
     *
     * Mengembalikan 204 atau 422 bila sudah ada absensi.
     */
    public function destroy(EmployeeSchedule $employeeSchedule): Response
    {
        $this->ensureNoAttendance($employeeSchedule);

        $employeeSchedule->delete();

        return response()->noContent();
    }

    /**
     * Upsert jadwal untuk rentang tanggal dalam satu transaksi.
     *
     * Menolak 422 dengan daftar tanggal bentrok bila sudah ada absensi.
     */
    public function batch(EmployeeScheduleBatchRequest $request): JsonResponse
    {
        $data = $request->validated();
        $employee = Employee::query()->where('uuid', $data['employee_id'])->firstOrFail();
        $result = $this->employeeScheduleService->batch($employee, $data);

        return response()->json([
            'message' => 'Jadwal berhasil diperbarui.',
            'data' => $result,
        ]);
    }

    private function loadSchedule(EmployeeSchedule $schedule): EmployeeSchedule
    {
        return $schedule->load(['employee:id,uuid,employee_number,full_name', 'shift']);
    }

    private function ensureNoAttendance(EmployeeSchedule $schedule): void
    {
        $hasAttendance = Attendance::query()
            ->where('employee_id', $schedule->employee_id)
            ->whereDate('date', $schedule->schedule_date->toDateString())
            ->exists();

        if ($hasAttendance) {
            abort(422, 'Jadwal tidak dapat diubah atau dihapus karena sudah ada data absensi.');
        }
    }
}
