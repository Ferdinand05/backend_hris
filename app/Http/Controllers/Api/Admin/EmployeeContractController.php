<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ContractStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeContract\IndexEmployeeContractRequest;
use App\Http\Requests\Admin\EmployeeContract\StoreEmployeeContractRequest;
use App\Http\Requests\Admin\EmployeeContract\UpdateEmployeeContractRequest;
use App\Http\Resources\Admin\EmployeeContractResource;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Services\EmployeeContractService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class EmployeeContractController extends Controller
{
    public function __construct(private readonly EmployeeContractService $employeeContractService) {}

    /**
     * Daftar kontrak karyawan terpaginasi, diurutkan berdasarkan start_date desc dan id desc.
     *
     * Mendukung filter status opsional serta per_page 1-100.
     */
    public function index(IndexEmployeeContractRequest $request, Employee $employee): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = $employee->contracts()->with('employee:id,uuid');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $contracts = $query
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return EmployeeContractResource::collection($contracts);
    }

    /**
     * Buat kontrak baru untuk karyawan.
     *
     * Mengembalikan 201 dengan data kontrak, atau 422 bila validasi gagal.
     */
    public function store(StoreEmployeeContractRequest $request, Employee $employee): EmployeeContractResource
    {
        $contract = $this->employeeContractService->create($employee, $request->validated());
        $contract->setRelation('employee', $employee);

        return new EmployeeContractResource($contract);
    }

    /**
     * Perbarui kontrak milik karyawan.
     *
     * Mengembalikan 200 dengan data kontrak terbaru, atau 422 bila validasi gagal.
     */
    public function update(UpdateEmployeeContractRequest $request, Employee $employee, EmployeeContract $contract): EmployeeContractResource
    {
        $contract = $this->employeeContractService->update($employee, $contract, $request->validated());
        $contract->setRelation('employee', $employee);

        return new EmployeeContractResource($contract);
    }

    /**
     * Hapus kontrak non-aktif milik karyawan.
     *
     * Mengembalikan 204 No Content, atau 422 bila kontrak masih aktif.
     */
    public function destroy(Employee $employee, EmployeeContract $contract): Response
    {
        if ($contract->status === ContractStatus::Active) {
            abort(422, 'Kontrak yang masih aktif tidak dapat dihapus.');
        }

        $contract->delete();

        return response()->noContent();
    }
}
