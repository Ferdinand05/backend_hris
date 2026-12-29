<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeJobHistory\StoreEmployeeJobHistoryRequest;
use App\Http\Requests\Admin\EmployeeJobHistory\UpdateEmployeeJobHistoryRequest;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Resources\Admin\EmployeeJobHistoryResource;
use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use App\Services\EmployeeJobHistoryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeJobHistoryController extends Controller
{
    public function __construct(private readonly EmployeeJobHistoryService $employeeJobHistoryService) {}

    /**
     * Daftar riwayat jabatan karyawan terpaginasi, diurutkan berdasarkan effective_date desc dan id desc.
     *
     * Relasi branch, department, position, dan manager di-eager load untuk mencegah N+1.
     */
    public function index(PaginationRequest $request, Employee $employee): AnonymousResourceCollection
    {
        $histories = $employee->jobHistories()
            ->with([
                'branch:id,code,name',
                'department:id,code,name',
                'position:id,code,name',
                'manager:id,uuid,employee_number,full_name',
            ])
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return EmployeeJobHistoryResource::collection($histories);
    }

    /**
     * Catat riwayat perubahan jabatan karyawan dan sinkronkan data master bila efektif.
     *
     * Mengembalikan 201 dengan data riwayat, atau 422 bila validasi gagal.
     */
    public function store(StoreEmployeeJobHistoryRequest $request, Employee $employee): EmployeeJobHistoryResource
    {
        $history = $this->employeeJobHistoryService->record(
            $employee,
            $request->validated(),
            $request->user()?->id,
        );

        $this->loadRelations($history);

        return new EmployeeJobHistoryResource($history);
    }

    /**
     * Koreksi notes atau effective_date pada riwayat jabatan, lalu sinkronkan data master.
     *
     * Mengembalikan 200 dengan data riwayat terbaru, atau 422 bila validasi gagal.
     */
    public function update(UpdateEmployeeJobHistoryRequest $request, Employee $employee, EmployeeJobHistory $jobHistory): EmployeeJobHistoryResource
    {
        $history = $this->employeeJobHistoryService->update($employee, $jobHistory, $request->validated());

        $this->loadRelations($history);

        return new EmployeeJobHistoryResource($history);
    }

    private function loadRelations(EmployeeJobHistory $history): void
    {
        $history->load([
            'branch:id,code,name',
            'department:id,code,name',
            'position:id,code,name',
            'manager:id,uuid,employee_number,full_name',
        ]);
    }
}
