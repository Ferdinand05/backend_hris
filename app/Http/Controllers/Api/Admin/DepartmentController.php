<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Resources\Admin\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    /**
     * Daftar departemen terpaginasi beserta ringkasan induknya, diurutkan berdasarkan nama.
     *
     * Mengembalikan 200 dengan koleksi departemen, atau 422 bila parameter query tidak valid.
     */
    public function index(PaginationRequest $request): AnonymousResourceCollection
    {
        $departments = Department::query()
            ->with('parent:id,code,name')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return DepartmentResource::collection($departments);
    }

    /**
     * Buat departemen baru.
     *
     * Mengembalikan 201 dengan data departemen, atau 422 bila validasi gagal.
     */
    public function store(DepartmentRequest $request): DepartmentResource
    {
        $department = Department::query()->create($request->validated());
        $department->load('parent:id,code,name');

        return new DepartmentResource($department);
    }

    /**
     * Tampilkan detail satu departemen beserta ringkasan induknya.
     *
     * Mengembalikan 200 dengan data departemen, atau 404 bila tidak ditemukan.
     */
    public function show(Department $department): DepartmentResource
    {
        $department->load('parent:id,code,name');

        return new DepartmentResource($department);
    }

    /**
     * Perbarui sebagian atau seluruh data departemen.
     *
     * Mengembalikan 200 dengan data departemen terbaru, atau 422 bila validasi gagal.
     */
    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        $department->update($request->validated());
        $department->load('parent:id,code,name');

        return new DepartmentResource($department);
    }

    /**
     * Hapus departemen yang belum direferensikan karyawan, posisi, atau sub-departemen.
     *
     * Mengembalikan 204 No Content, atau 422 bila masih dipakai.
     */
    public function destroy(Department $department): Response
    {
        if ($department->children()->exists()
            || $department->positions()->exists()
            || $department->employees()->withTrashed()->exists()) {
            abort(422, 'Departemen tidak dapat dihapus karena masih digunakan oleh karyawan, posisi, atau memiliki sub-departemen.');
        }

        $department->delete();

        return response()->noContent();
    }
}
