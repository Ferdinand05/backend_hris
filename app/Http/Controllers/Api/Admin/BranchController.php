<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchRequest;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Resources\Admin\BranchResource;
use App\Models\Branch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BranchController extends Controller
{
    /**
     * Daftar cabang terpaginasi, diurutkan berdasarkan nama.
     *
     * Mengembalikan 200 dengan koleksi cabang, atau 422 bila parameter query tidak valid.
     */
    public function index(PaginationRequest $request): AnonymousResourceCollection
    {
        $branches = Branch::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return BranchResource::collection($branches);
    }

    /**
     * Buat cabang baru.
     *
     * Mengembalikan 201 dengan data cabang, atau 422 bila validasi gagal.
     */
    public function store(BranchRequest $request): BranchResource
    {
        $branch = Branch::query()->create($request->validated());

        return new BranchResource($branch);
    }

    /**
     * Tampilkan detail satu cabang.
     *
     * Mengembalikan 200 dengan data cabang, atau 404 bila tidak ditemukan.
     */
    public function show(Branch $branch): BranchResource
    {
        return new BranchResource($branch);
    }

    /**
     * Perbarui sebagian atau seluruh data cabang.
     *
     * Mengembalikan 200 dengan data cabang terbaru, atau 422 bila validasi gagal.
     */
    public function update(BranchRequest $request, Branch $branch): BranchResource
    {
        $branch->update($request->validated());

        return new BranchResource($branch);
    }

    /**
     * Hapus cabang yang belum direferensikan karyawan.
     *
     * Mengembalikan 204 No Content, atau 422 bila cabang masih dipakai.
     */
    public function destroy(Branch $branch): Response
    {
        if ($branch->employees()->withTrashed()->exists()) {
            abort(422, 'Cabang tidak dapat dihapus karena masih digunakan oleh karyawan.');
        }

        $branch->delete();

        return response()->noContent();
    }
}
