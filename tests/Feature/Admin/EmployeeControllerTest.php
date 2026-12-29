<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_store_uploads_employee_photo_to_r2_disk(): void
    {
        Storage::fake('r2');
        $headers = array_merge($this->adminHeaders(), ['Accept' => 'application/json']);

        $response = $this->withHeaders($headers)->post('/api/admin/employees', [
            'employee_number' => 'EMP-PHOTO',
            'full_name' => 'Karyawan Berfoto',
            'join_date' => '2024-03-01',
            'photo' => UploadedFile::fake()->image('budi.jpg', 400, 400),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-PHOTO');

        $photoPath = $response->json('data.photo_path');
        $this->assertIsString($photoPath);
        $this->assertStringStartsWith('employees/photos/', $photoPath);
        Storage::disk('r2')->assertExists($photoPath);
        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-PHOTO',
            'photo_path' => $photoPath,
        ]);
    }

    public function test_store_validates_photo_upload(): void
    {
        Storage::fake('r2');
        $headers = array_merge($this->adminHeaders(), ['Accept' => 'application/json']);

        $this->withHeaders($headers)->post('/api/admin/employees', [
            'employee_number' => 'EMP-BADPHOTO',
            'full_name' => 'Foto Salah',
            'join_date' => '2024-01-01',
            'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo']);

        $this->withHeaders($headers)->post('/api/admin/employees', [
            'employee_number' => 'EMP-BIGPHOTO',
            'full_name' => 'Foto Besar',
            'join_date' => '2024-01-01',
            'photo' => UploadedFile::fake()->image('besar.jpg', 200, 200)->size(5121),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo']);

        Storage::disk('r2')->assertDirectoryEmpty('employees/photos');
        $this->assertDatabaseMissing('employees', ['employee_number' => 'EMP-BADPHOTO']);
        $this->assertDatabaseMissing('employees', ['employee_number' => 'EMP-BIGPHOTO']);
    }

    public function test_update_replaces_photo_and_deletes_old_photo_from_r2(): void
    {
        Storage::fake('r2');
        Storage::disk('r2')->put('employees/photos/old.jpg', 'old-photo');
        $employee = Employee::factory()->create(['photo_path' => 'employees/photos/old.jpg']);
        $headers = array_merge($this->adminHeaders(), ['Accept' => 'application/json']);

        $response = $this->withHeaders($headers)->put("/api/admin/employees/{$employee->uuid}", [
            'full_name' => 'Nama Dengan Foto Baru',
            'photo' => UploadedFile::fake()->image('baru.png', 300, 300),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.full_name', 'Nama Dengan Foto Baru');

        $newPhotoPath = $response->json('data.photo_path');
        $this->assertIsString($newPhotoPath);
        $this->assertNotSame('employees/photos/old.jpg', $newPhotoPath);
        $this->assertStringStartsWith('employees/photos/', $newPhotoPath);
        Storage::disk('r2')->assertExists($newPhotoPath);
        Storage::disk('r2')->assertMissing('employees/photos/old.jpg');
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'photo_path' => $newPhotoPath,
        ]);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'nickname' => 'Tetap Berfoto',
            ])
            ->assertOk()
            ->assertJsonPath('data.photo_path', $newPhotoPath);

        Storage::disk('r2')->assertExists($newPhotoPath);
    }

    public function test_store_creates_employee_with_relations_and_compact_summary(): void
    {
        $branch = Branch::factory()->create(['name' => 'Cabang Jakarta']);
        $department = Department::factory()->create(['name' => 'IT']);
        $position = Position::factory()->create([
            'department_id' => $department->id,
            'name' => 'Developer',
        ]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-100',
                'full_name' => 'Budi Santoso',
                'nickname' => 'Budi',
                'nik' => '3171000000000001',
                'npwp' => '123456789012345',
                'bpjs_kesehatan_number' => 'BPJS-KES-1',
                'bpjs_ketenagakerjaan_number' => 'BPJS-TK-1',
                'gender' => 'male',
                'birth_place' => 'Jakarta',
                'birth_date' => '1995-05-20',
                'marital_status' => 'single',
                'ptkp_status' => 'TK/1',
                'phone' => '08123456789',
                'personal_email' => 'budi@example.com',
                'address' => 'Jl. Merdeka',
                'emergency_contact_name' => 'Ani',
                'emergency_contact_phone' => '08987654321',
                'bank_name' => 'BCA',
                'bank_account_number' => '1234567890',
                'bank_account_holder' => 'Budi Santoso',
                'branch_id' => $branch->id,
                'department_id' => $department->id,
                'position_id' => $position->id,
                'employment_status' => 'contract',
                'join_date' => '2024-01-15',
                'resign_date' => '2025-01-15',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.user_id', null)
            ->assertJsonPath('data.has_account', false)
            ->assertJsonPath('data.employee_number', 'EMP-100')
            ->assertJsonPath('data.full_name', 'Budi Santoso')
            ->assertJsonPath('data.birth_date', '1995-05-20')
            ->assertJsonPath('data.ptkp_status', 'TK/1')
            ->assertJsonPath('data.employment_status', 'contract')
            ->assertJsonPath('data.join_date', '2024-01-15')
            ->assertJsonPath('data.resign_date', '2025-01-15')
            ->assertJsonPath('data.branch.id', $branch->id)
            ->assertJsonPath('data.branch.code', $branch->code)
            ->assertJsonPath('data.branch.name', 'Cabang Jakarta')
            ->assertJsonPath('data.department.id', $department->id)
            ->assertJsonPath('data.department.name', 'IT')
            ->assertJsonPath('data.position.id', $position->id)
            ->assertJsonPath('data.position.name', 'Developer');

        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-100',
            'full_name' => 'Budi Santoso',
            'nik' => '3171000000000001',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'employment_status' => 'contract',
        ]);
    }

    public function test_store_uses_defaults_when_optional_fields_are_omitted(): void
    {
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-101',
                'full_name' => 'Minimal Employee',
                'join_date' => '2024-02-01',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.ptkp_status', 'TK/0')
            ->assertJsonPath('data.employment_status', 'permanent')
            ->assertJsonPath('data.has_account', false)
            ->assertJsonPath('data.branch', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.position', null);

        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-101',
            'ptkp_status' => 'TK/0',
            'employment_status' => 'permanent',
        ]);
    }

    public function test_store_validates_required_fields_enums_and_unique_values_including_trashed(): void
    {
        $deleted = Employee::factory()->create([
            'employee_number' => 'EMP-DEL',
            'nik' => 'NIK-DEL',
        ]);
        $deleted->delete();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_number', 'full_name', 'join_date']);

        $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-DEL',
                'full_name' => 'Budi',
                'nik' => 'NIK-DEL',
                'gender' => 'x',
                'marital_status' => 'x',
                'ptkp_status' => 'X/0',
                'employment_status' => 'x',
                'join_date' => 'not-a-date',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'employee_number',
                'nik',
                'gender',
                'marital_status',
                'ptkp_status',
                'employment_status',
                'join_date',
            ]);
    }

    public function test_employee_uuid_is_generated_and_numeric_ids_return_404(): void
    {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $headers = $this->adminHeaders();

        $this->assertTrue(Str::isUuid($employee->uuid));
        $this->assertNotSame($employee->uuid, $other->uuid);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->id}")
            ->assertNotFound();

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees/123')
            ->assertNotFound();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->id}", ['full_name' => 'Tidak Boleh Berubah'])
            ->assertNotFound();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->id}/contracts")
            ->assertNotFound();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}")
            ->assertOk()
            ->assertJsonPath('data.id', $employee->uuid);
    }

    public function test_store_validates_position_department_manager_and_date_relations(): void
    {
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionInA = Position::factory()->create(['department_id' => $departmentA->id]);
        $trashedManager = Employee::factory()->create();
        $trashedManager->delete();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-REL-1',
                'full_name' => 'Relation Employee',
                'department_id' => $departmentB->id,
                'position_id' => $positionInA->id,
                'join_date' => '2024-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position_id.0', 'Posisi yang dipilih tidak termasuk dalam departemen yang dipilih.');

        $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-REL-2',
                'full_name' => 'Date Employee',
                'join_date' => '2024-06-01',
                'resign_date' => '2024-05-31',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.resign_date.0', 'Tanggal resign tidak boleh sebelum tanggal bergabung.');

        $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-REL-3',
                'full_name' => 'Manager Employee',
                'manager_id' => $trashedManager->uuid,
                'join_date' => '2024-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id']);
    }

    public function test_index_searches_by_name_and_employee_number_case_insensitively(): void
    {
        Employee::factory()->create([
            'full_name' => 'Alice Wijaya',
            'employee_number' => 'EMP-A01',
        ]);
        Employee::factory()->create([
            'full_name' => 'Bob Pratama',
            'employee_number' => 'EMP-B02',
        ]);
        $trashed = Employee::factory()->create([
            'full_name' => 'Alice Trashed',
            'employee_number' => 'EMP-DEL',
        ]);
        $trashed->delete();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?search=alice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Alice Wijaya');

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?search=b02')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Bob Pratama');
    }

    public function test_index_filters_by_branch_department_status_and_without_account(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $user = User::factory()->create();

        $alice = Employee::factory()->create([
            'full_name' => 'Alice Wijaya',
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'employment_status' => 'contract',
            'user_id' => null,
        ]);
        $bob = Employee::factory()->create([
            'full_name' => 'Bob Pratama',
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'employment_status' => 'permanent',
            'user_id' => $user->id,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees?branch_id={$branchA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alice->uuid)
            ->assertJsonPath('data.0.branch.id', $branchA->id)
            ->assertJsonPath('data.0.has_account', false);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees?department_id={$departmentB->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bob->uuid)
            ->assertJsonPath('data.0.department.id', $departmentB->id)
            ->assertJsonPath('data.0.user_id', $user->id)
            ->assertJsonPath('data.0.has_account', true);

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?employment_status=contract')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alice->uuid);

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?without_account=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alice->uuid);

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?without_account=false')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_paginates_and_sorts_by_full_name(): void
    {
        Employee::factory()->create(['full_name' => 'Zeta Employee']);
        Employee::factory()->create(['full_name' => 'Alpha Employee']);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/admin/employees?per_page=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Alpha Employee')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);

        $this->withHeaders($headers)
            ->getJson('/api/admin/employees?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', 'Zeta Employee');
    }

    public function test_show_returns_employee_with_compact_relations(): void
    {
        $branch = Branch::factory()->create();
        $department = Department::factory()->create();
        $position = Position::factory()->create(['department_id' => $department->id]);
        $employee = Employee::factory()->create([
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
        ]);
        $manager = Employee::factory()->create();
        $employee->update(['manager_id' => $manager->id]);
        $linkedUser = User::factory()->create([
            'name' => 'Akun Karyawan',
            'email' => 'karyawan@example.com',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $employee->update(['user_id' => $linkedUser->id]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}")
            ->assertOk()
            ->assertJsonPath('data.id', $employee->uuid)
            ->assertJsonPath('data.branch.id', $branch->id)
            ->assertJsonPath('data.department.id', $department->id)
            ->assertJsonPath('data.position.id', $position->id)
            ->assertJsonPath('data.manager_id', $manager->uuid)
            ->assertJsonPath('data.manager.id', $manager->uuid)
            ->assertJsonPath('data.manager.employee_number', $manager->employee_number)
            ->assertJsonPath('data.manager.full_name', $manager->full_name)
            ->assertJsonPath('data.user.id', $linkedUser->id)
            ->assertJsonPath('data.user.name', 'Akun Karyawan')
            ->assertJsonPath('data.user.email', 'karyawan@example.com')
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.user.is_active', true);

        $unlinked = Employee::factory()->create(['user_id' => null, 'manager_id' => null]);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$unlinked->uuid}")
            ->assertOk()
            ->assertJsonPath('data.manager', null)
            ->assertJsonPath('data.user', null);
    }

    public function test_update_supports_partial_payload_and_requires_position_to_match_department(): void
    {
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionInA = Position::factory()->create(['department_id' => $departmentA->id]);
        $employee = Employee::factory()->create([
            'full_name' => 'Nama Lama',
            'department_id' => $departmentA->id,
            'position_id' => $positionInA->id,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'full_name' => 'Nama Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Nama Baru')
            ->assertJsonPath('data.employee_number', $employee->employee_number)
            ->assertJsonPath('data.department_id', $departmentA->id)
            ->assertJsonPath('data.position_id', $positionInA->id);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'department_id' => $departmentB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position_id.0', 'Posisi yang dipilih tidak termasuk dalam departemen yang dipilih.');

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'department_id' => $departmentB->id,
                'position_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.department_id', $departmentB->id)
            ->assertJsonPath('data.position_id', null)
            ->assertJsonPath('data.position', null);

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'department_id' => $departmentB->id,
            'position_id' => null,
        ]);
    }

    public function test_update_rejects_self_manager_and_invalid_resign_date(): void
    {
        $employee = Employee::factory()->create(['join_date' => '2024-01-15']);
        $manager = Employee::factory()->create();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'manager_id' => $employee->uuid,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.manager_id.0', 'Karyawan tidak dapat menjadi atasan bagi dirinya sendiri.');

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'manager_id' => $manager->uuid,
            ])
            ->assertOk()
            ->assertJsonPath('data.manager_id', $manager->uuid);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}", [
                'resign_date' => '2023-12-31',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.resign_date.0', 'Tanggal resign tidak boleh sebelum tanggal bergabung.');
    }

    public function test_destroy_soft_deletes_employee_and_unlinks_user_without_revoking_tokens(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->createToken('api-token');
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}")
            ->assertNoContent();

        $this->assertSoftDeleted('employees', [
            'id' => $employee->id,
            'user_id' => null,
        ]);

        $trashed = Employee::withTrashed()->findOrFail($employee->id);
        $this->assertNull($trashed->user_id);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertModelExists($user);
        $this->assertSame(1, $user->tokens()->count());

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}")
            ->assertNotFound();
    }

    public function test_store_creates_initial_hire_job_history(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $branch = Branch::factory()->create();
        $department = Department::factory()->create();
        $position = Position::factory()->create(['department_id' => $department->id]);
        $manager = Employee::factory()->create();
        $headers = $this->bearerHeaders($admin);

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/employees', [
                'employee_number' => 'EMP-HIRE-1',
                'full_name' => 'Karyawan Baru',
                'branch_id' => $branch->id,
                'department_id' => $department->id,
                'position_id' => $position->id,
                'manager_id' => $manager->uuid,
                'join_date' => '2024-02-01',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('employee_job_histories', [
            'employee_id' => Employee::query()->where('employee_number', 'EMP-HIRE-1')->value('id'),
            'change_type' => 'hire',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'manager_id' => $manager->id,
            'effective_date' => '2024-02-01',
            'created_by' => $admin->id,
        ]);
    }
}
