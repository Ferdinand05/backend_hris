<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeDocument\StoreEmployeeDocumentRequest;
use App\Http\Requests\Admin\PaginationRequest;
use App\Http\Resources\Admin\EmployeeDocumentResource;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\EmployeeDocumentService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

class EmployeeDocumentController extends Controller
{
    public function __construct(private readonly EmployeeDocumentService $employeeDocumentService) {}

    /**
     * Daftar dokumen karyawan terpaginasi, diurutkan berdasarkan created_at desc dan id desc.
     */
    public function index(PaginationRequest $request, Employee $employee): AnonymousResourceCollection
    {
        $documents = $employee->documents()
            ->with('employee:id,uuid')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return EmployeeDocumentResource::collection($documents);
    }

    /**
     * Unggah dokumen karyawan ke Cloudflare R2.
     *
     * Mengembalikan 201 dengan data dokumen, atau 422 bila validasi gagal.
     */
    public function store(StoreEmployeeDocumentRequest $request, Employee $employee): EmployeeDocumentResource
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $document = $this->employeeDocumentService->upload(
            $employee,
            $request->validated(),
            $file,
            $request->user()?->id,
        );
        $document->setRelation('employee', $employee);

        return new EmployeeDocumentResource($document);
    }

    /**
     * Hapus dokumen karyawan dari database dan Cloudflare R2.
     *
     * Mengembalikan 204 No Content.
     */
    public function destroy(Employee $employee, EmployeeDocument $document): Response
    {
        $this->employeeDocumentService->delete($document);

        return response()->noContent();
    }
}
