<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Requests\Admin\PositionRequest;
use App\Http\Resources\Admin\PositionResource;
use App\Models\Position;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PositionController extends Controller
{
    /**
     * Daftar posisi terpaginasi beserta ringkasan departemennya, diurutkan berdasarkan nama.
     *
     * Mengembalikan 200 dengan koleksi posisi, atau 422 bila parameter query tidak valid.
     */
    public function index(PaginationRequest $request): AnonymousResourceCollection
    {
        $positions = Position::query()
            ->with('department:id,code,name')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return PositionResource::collection($positions);
    }

    /**
     * Buat posisi baru.
     *
     * Mengembalikan 201 dengan data posisi, atau 422 bila validasi gagal.
     */
    public function store(PositionRequest $request): PositionResource
    {
        $position = Position::query()->create($request->validated());
        $position->load('department:id,code,name');

        return new PositionResource($position);
    }

    /**
     * Tampilkan detail satu posisi beserta ringkasan departemennya.
     *
     * Mengembalikan 200 dengan data posisi, atau 404 bila tidak ditemukan.
     */
    public function show(Position $position): PositionResource
    {
        $position->load('department:id,code,name');

        return new PositionResource($position);
    }

    /**
     * Perbarui sebagian atau seluruh data posisi.
     *
     * Mengembalikan 200 dengan data posisi terbaru, atau 422 bila validasi gagal.
     */
    public function update(PositionRequest $request, Position $position): PositionResource
    {
        $position->update($request->validated());
        $position->load('department:id,code,name');

        return new PositionResource($position);
    }

    /**
     * Hapus posisi yang belum direferensikan karyawan.
     *
     * Mengembalikan 204 No Content, atau 422 bila posisi masih dipakai.
     */
    public function destroy(Position $position): Response
    {
        if ($position->employees()->withTrashed()->exists()) {
            abort(422, 'Posisi tidak dapat dihapus karena masih digunakan oleh karyawan.');
        }

        $position->delete();

        return response()->noContent();
    }
}
