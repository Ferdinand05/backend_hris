<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class EmployeeDocumentService
{
    private const DISK = 'r2';

    /**
     * Upload a document to R2 and persist its metadata.
     *
     * @param  array<string, mixed>  $data
     */
    public function upload(Employee $employee, array $data, UploadedFile $file, ?int $uploadedBy = null): EmployeeDocument
    {
        $path = $file->store("employees/{$employee->id}/documents", self::DISK);

        if ($path === false) {
            throw new RuntimeException('Gagal mengunggah dokumen karyawan.');
        }

        try {
            return $employee->documents()->create([
                'document_type' => $data['document_type'],
                'title' => $this->resolveTitle($data, $file),
                'file_path' => $path,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize() ?: null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'uploaded_by' => $uploadedBy,
            ]);
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }
    }

    /**
     * Delete a document record and its file from R2.
     */
    public function delete(EmployeeDocument $document): void
    {
        DB::transaction(function () use ($document): void {
            $path = $document->file_path;

            $document->delete();

            if (Storage::disk(self::DISK)->delete($path) === false) {
                throw new RuntimeException('Gagal menghapus dokumen dari penyimpanan.');
            }
        });
    }

    /**
     * Resolve the document title from title/document_name or fall back to the original filename.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveTitle(array $data, UploadedFile $file): string
    {
        $title = $data['title'] ?? $data['document_name'] ?? null;

        if (is_string($title) && trim($title) !== '') {
            return $title;
        }

        return Str::limit($file->getClientOriginalName(), 150, '');
    }
}
