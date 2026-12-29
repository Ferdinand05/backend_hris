<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class EmployeeDocumentControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_upload_stores_document_on_r2_and_returns_metadata_with_file_url(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.test']);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $employee = Employee::factory()->create();
        $headers = array_merge($this->bearerHeaders($admin), ['Accept' => 'application/json']);

        $response = $this->withHeaders($headers)->post("/api/admin/employees/{$employee->uuid}/documents", [
            'document_type' => 'ktp',
            'title' => 'Kartu Tanda Penduduk',
            'file' => UploadedFile::fake()->create('ktp.pdf', 120, 'application/pdf'),
            'expiry_date' => '2030-12-31',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->uuid)
            ->assertJsonPath('data.document_type', 'ktp')
            ->assertJsonPath('data.title', 'Kartu Tanda Penduduk')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.expiry_date', '2030-12-31')
            ->assertJsonPath('data.uploaded_by', $admin->id);

        $filePath = $response->json('data.file_path');
        $fileUrl = $response->json('data.file_url');

        $this->assertIsString($filePath);
        $this->assertStringStartsWith("employees/{$employee->id}/documents/", $filePath);
        $this->assertIsString($fileUrl);
        $this->assertStringStartsWith('https://cdn.example.test/', $fileUrl);
        $this->assertStringEndsWith($filePath, $fileUrl);
        $this->assertNotNull($response->json('data.file_size'));

        Storage::disk('r2')->assertExists($filePath);
        $this->assertDatabaseHas('employee_documents', [
            'id' => $response->json('data.id'),
            'employee_id' => $employee->id,
            'file_path' => $filePath,
            'title' => 'Kartu Tanda Penduduk',
            'uploaded_by' => $admin->id,
        ]);
    }

    public function test_upload_uses_document_name_alias_or_original_filename_as_title(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.test']);
        $employee = Employee::factory()->create();
        $headers = array_merge($this->adminHeaders(), ['Accept' => 'application/json']);

        $this->withHeaders($headers)->post("/api/admin/employees/{$employee->uuid}/documents", [
            'document_type' => 'kk',
            'document_name' => 'Kartu Keluarga',
            'file' => UploadedFile::fake()->create('kk.pdf', 50, 'application/pdf'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Kartu Keluarga');

        $response = $this->withHeaders($headers)->post("/api/admin/employees/{$employee->uuid}/documents", [
            'document_type' => 'npwp',
            'file' => UploadedFile::fake()->create('npwp-asli.pdf', 50, 'application/pdf'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'npwp-asli.pdf');

        $this->assertStringStartsWith(
            "employees/{$employee->id}/documents/",
            $response->json('data.file_path'),
        );
    }

    public function test_index_lists_documents_sorted_and_paginated_per_employee(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.test']);
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();

        $older = EmployeeDocument::factory()->create([
            'employee_id' => $employee->id,
            'title' => 'Dokumen Lama',
        ]);
        $newer = EmployeeDocument::factory()->create([
            'employee_id' => $employee->id,
            'title' => 'Dokumen Baru',
        ]);
        EmployeeDocument::factory()->create([
            'employee_id' => $otherEmployee->id,
            'title' => 'Dokumen Lain',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/documents?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.title', 'Dokumen Baru')
            ->assertJsonPath('meta.total', 2);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/documents?per_page=1&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.0.title', 'Dokumen Lama');
    }

    public function test_upload_validates_required_fields_mime_size_and_metadata(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.test']);
        $employee = Employee::factory()->create();
        $headers = array_merge($this->adminHeaders(), ['Accept' => 'application/json']);

        $this->withHeaders($headers)
            ->post("/api/admin/employees/{$employee->uuid}/documents", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document_type', 'file']);

        $this->withHeaders($headers)
            ->post("/api/admin/employees/{$employee->uuid}/documents", [
                'document_type' => str_repeat('a', 51),
                'title' => str_repeat('b', 151),
                'document_name' => str_repeat('c', 151),
                'file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
                'expiry_date' => 'not-a-date',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document_type', 'title', 'document_name', 'file', 'expiry_date']);

        $this->withHeaders($headers)
            ->post("/api/admin/employees/{$employee->uuid}/documents", [
                'document_type' => 'ijazah',
                'file' => UploadedFile::fake()->create('ijazah.pdf', 5121, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertDatabaseCount('employee_documents', 0);
        Storage::disk('r2')->assertDirectoryEmpty("employees/{$employee->id}/documents");
    }

    public function test_destroy_deletes_record_and_r2_file_and_scopes_other_employee_documents(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.test']);
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();

        $filePath = "employees/{$employee->id}/documents/ktp.pdf";
        Storage::disk('r2')->put($filePath, 'ktp-content');
        $document = EmployeeDocument::factory()->create([
            'employee_id' => $employee->id,
            'file_path' => $filePath,
        ]);

        $otherFilePath = "employees/{$otherEmployee->id}/documents/kk.pdf";
        Storage::disk('r2')->put($otherFilePath, 'kk-content');
        $otherDocument = EmployeeDocument::factory()->create([
            'employee_id' => $otherEmployee->id,
            'file_path' => $otherFilePath,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}/documents/{$document->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('employee_documents', ['id' => $document->id]);
        Storage::disk('r2')->assertMissing($filePath);

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}/documents/{$otherDocument->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('employee_documents', ['id' => $otherDocument->id]);
        Storage::disk('r2')->assertExists($otherFilePath);
    }
}
