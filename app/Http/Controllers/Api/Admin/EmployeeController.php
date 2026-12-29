<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeIndexRequest;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Http\Resources\Admin\EmployeeResource;
use App\Models\Employee;
use App\Services\EmployeeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EmployeeController extends Controller
{
    private const PHOTO_DISK = 'r2';

    private const PHOTO_DIRECTORY = 'employees/photos';

    public function __construct(private readonly EmployeeService $employeeService) {}

    /**
     * Daftar karyawan terpaginasi dengan pencarian nama/nomor karyawan dan filter.
     *
     * Mendukung filter branch_id, department_id, employment_status, tanpa akun, serta pencarian case-insensitive.
     */
    public function index(EmployeeIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = Employee::query()
            ->with([
                'branch:id,code,name',
                'department:id,code,name',
                'position:id,code,name',
                'manager:id,uuid,employee_number,full_name',
                'user:id,name,email,role,is_active',
            ]);

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = trim((string) $filters['search']);
            $like = '%'.$search.'%';

            $query->where(function (Builder $query) use ($like): void {
                $query->where('full_name', 'ilike', $like)
                    ->orWhere('employee_number', 'ilike', $like);
            });
        }

        if (array_key_exists('branch_id', $filters) && $filters['branch_id'] !== null) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (array_key_exists('department_id', $filters) && $filters['department_id'] !== null) {
            $query->where('department_id', $filters['department_id']);
        }

        if (isset($filters['employment_status']) && $filters['employment_status'] !== null) {
            $query->where('employment_status', $filters['employment_status']);
        }

        if ($request->boolean('without_account')) {
            $query->whereNull('user_id');
        }

        $employees = $query
            ->orderBy('full_name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return EmployeeResource::collection($employees);
    }

    /**
     * Buat data karyawan baru, termasuk unggah foto ke Cloudflare R2 bila ada.
     *
     * Mengembalikan 201 dengan data karyawan, atau 422 bila validasi gagal.
     */
    public function store(EmployeeRequest $request): EmployeeResource
    {
        $data = $request->validated();
        unset($data['photo']);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storePhoto($request->file('photo'));
            $data['photo_path'] = $photoPath;
        }

        try {
            $employee = $this->employeeService->create($data);
        } catch (Throwable $exception) {
            $this->deletePhoto($photoPath);
            throw $exception;
        }

        $employee->load(['branch:id,code,name', 'department:id,code,name', 'position:id,code,name', 'manager:id,uuid,employee_number,full_name', 'user:id,name,email,role,is_active']);

        return new EmployeeResource($employee);
    }

    /**
     * Tampilkan detail satu karyawan beserta ringkasan cabang, departemen, dan posisi.
     *
     * Mengembalikan 200 dengan data karyawan, atau 404 bila tidak ditemukan.
     */
    public function show(Employee $employee): EmployeeResource
    {
        $employee->load(['branch:id,code,name', 'department:id,code,name', 'position:id,code,name', 'manager:id,uuid,employee_number,full_name', 'user:id,name,email,role,is_active']);

        return new EmployeeResource($employee);
    }

    /**
     * Perbarui sebagian atau seluruh data karyawan, termasuk ganti foto di Cloudflare R2 bila ada.
     *
     * Mengembalikan 200 dengan data karyawan terbaru, atau 422 bila validasi gagal.
     */
    public function update(EmployeeRequest $request, Employee $employee): EmployeeResource
    {
        $data = $request->validated();
        unset($data['photo']);

        $oldPhotoPath = $employee->photo_path;
        $newPhotoPath = null;

        if ($request->hasFile('photo')) {
            $newPhotoPath = $this->storePhoto($request->file('photo'));
            $data['photo_path'] = $newPhotoPath;
        }

        try {
            $employee->update($data);
        } catch (Throwable $exception) {
            $this->deletePhoto($newPhotoPath);
            throw $exception;
        }

        if ($newPhotoPath !== null && $oldPhotoPath !== null && $oldPhotoPath !== $newPhotoPath) {
            $this->deletePhoto($oldPhotoPath);
        }

        $employee->load(['branch:id,code,name', 'department:id,code,name', 'position:id,code,name', 'manager:id,uuid,employee_number,full_name', 'user:id,name,email,role,is_active']);

        return new EmployeeResource($employee);
    }

    /**
     * Soft delete karyawan dan lepaskan tautan akun user tanpa menghapus user atau tokennya.
     *
     * Mengembalikan 204 No Content.
     */
    public function destroy(Employee $employee): Response
    {
        DB::transaction(function () use ($employee): void {
            $employee->update(['user_id' => null]);
            $employee->delete();
        });

        return response()->noContent();
    }

    private function storePhoto(UploadedFile $photo): string
    {
        $path = $photo->store(self::PHOTO_DIRECTORY, self::PHOTO_DISK);

        if ($path === false) {
            throw new RuntimeException('Gagal mengunggah foto karyawan.');
        }

        return $path;
    }

    private function deletePhoto(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::PHOTO_DISK)->delete($path);
        }
    }
}
