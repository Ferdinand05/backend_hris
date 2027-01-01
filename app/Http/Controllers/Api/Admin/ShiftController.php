<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShiftIndexRequest;
use App\Http\Requests\Admin\ShiftRequest;
use App\Http\Resources\Admin\ShiftResource;
use App\Models\Shift;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ShiftController extends Controller
{
    /**
     * Daftar shift terpaginasi, diurutkan berdasarkan nama.
     *
     * Mendukung filter is_active. Mengembalikan 200 atau 422 bila query tidak valid.
     */
    public function index(ShiftIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = Shift::query();

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $shifts = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return ShiftResource::collection($shifts);
    }

    /**
     * Buat shift baru. is_overnight dihitung otomatis dari jam pulang < jam masuk.
     *
     * Mengembalikan 201 atau 422 bila validasi gagal.
     */
    public function store(ShiftRequest $request): ShiftResource
    {
        $data = $request->validated();
        $data['clock_in_time'] = $this->normalizeTime($data['clock_in_time']);
        $data['clock_out_time'] = $this->normalizeTime($data['clock_out_time']);
        $data['is_overnight'] = $data['clock_out_time'] < $data['clock_in_time'];

        $shift = Shift::query()->create($data);

        return new ShiftResource($shift);
    }

    /**
     * Perbarui shift tanpa mengubah snapshot absensi lama.
     *
     * Mengembalikan 200 atau 422 bila validasi gagal.
     */
    public function update(ShiftRequest $request, Shift $shift): ShiftResource
    {
        $data = $request->validated();
        $clockIn = $this->normalizeTime($data['clock_in_time'] ?? $shift->clock_in_time);
        $clockOut = $this->normalizeTime($data['clock_out_time'] ?? $shift->clock_out_time);

        if (array_key_exists('clock_in_time', $data)) {
            $data['clock_in_time'] = $clockIn;
        }

        if (array_key_exists('clock_out_time', $data)) {
            $data['clock_out_time'] = $clockOut;
        }

        $data['is_overnight'] = $clockOut < $clockIn;

        $shift->update($data);

        return new ShiftResource($shift);
    }

    /**
     * Soft-delete shift bila tidak dipakai jadwal mulai hari ini ke depan.
     *
     * Mengembalikan 204 atau 422 bila shift masih dipakai jadwal aktif.
     */
    public function destroy(Shift $shift): Response
    {
        $today = CarbonImmutable::now(AttendanceService::TIMEZONE)->toDateString();

        if ($shift->employeeSchedules()->whereDate('schedule_date', '>=', $today)->exists()) {
            abort(422, 'Shift tidak dapat dihapus karena masih digunakan pada jadwal aktif.');
        }

        $shift->delete();

        return response()->noContent();
    }

    private function normalizeTime(string $time): string
    {
        return substr_count($time, ':') === 1 ? $time.':00' : $time;
    }
}
