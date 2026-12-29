<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class EmployeeJobHistoryControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_store_records_snapshot_merges_omitted_fields_and_syncs_employee(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $departmentA = Department::factory()->create();
        $positionA = Position::factory()->create(['department_id' => $departmentA->id]);
        $manager = Employee::factory()->create();
        $employee = Employee::factory()->create([
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
            'manager_id' => null,
        ]);
        $headers = array_merge($this->bearerHeaders($admin), ['Accept' => 'application/json']);
        $effectiveDate = now()->toDateString();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'transfer',
                'branch_id' => $branchB->id,
                'effective_date' => $effectiveDate,
                'notes' => 'Mutasi cabang',
            ])
            ->assertCreated()
            ->assertJsonPath('data.change_type', 'transfer')
            ->assertJsonPath('data.effective_date', $effectiveDate)
            ->assertJsonPath('data.notes', 'Mutasi cabang')
            ->assertJsonPath('data.branch.id', $branchB->id)
            ->assertJsonPath('data.branch.code', $branchB->code)
            ->assertJsonPath('data.branch.name', $branchB->name)
            ->assertJsonPath('data.department.id', $departmentA->id)
            ->assertJsonPath('data.position.id', $positionA->id)
            ->assertJsonPath('data.manager', null);

        $this->assertDatabaseHas('employee_job_histories', [
            'employee_id' => $employee->id,
            'change_type' => 'transfer',
            'branch_id' => $branchB->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
            'manager_id' => null,
            'effective_date' => $effectiveDate,
            'notes' => 'Mutasi cabang',
            'created_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $branchB->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
            'manager_id' => null,
        ]);

        $employee->refresh();
        $this->assertSame($branchB->id, $employee->branch_id);
        $this->assertSame($departmentA->id, $employee->department_id);
        $this->assertSame($positionA->id, $employee->position_id);
        $this->assertNull($employee->manager_id);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'mutation',
                'branch_id' => null,
                'department_id' => null,
                'position_id' => null,
                'manager_id' => null,
                'effective_date' => $effectiveDate,
            ])
            ->assertCreated()
            ->assertJsonPath('data.branch', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.position', null)
            ->assertJsonPath('data.manager', null);

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => null,
            'department_id' => null,
            'position_id' => null,
            'manager_id' => null,
        ]);
    }

    public function test_store_future_history_stores_snapshot_without_syncing_employee(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionA = Position::factory()->create(['department_id' => $departmentA->id]);
        $positionB = Position::factory()->create(['department_id' => $departmentB->id]);
        $manager = Employee::factory()->create();
        $employee = Employee::factory()->create([
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
            'manager_id' => null,
        ]);
        $headers = $this->adminHeaders();
        $futureDate = now()->addDay()->toDateString();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'promotion',
                'branch_id' => $branchB->id,
                'department_id' => $departmentB->id,
                'position_id' => $positionB->id,
                'manager_id' => $manager->uuid,
                'effective_date' => $futureDate,
                'notes' => 'Promosi mendatang',
            ])
            ->assertCreated()
            ->assertJsonPath('data.branch.id', $branchB->id)
            ->assertJsonPath('data.department.id', $departmentB->id)
            ->assertJsonPath('data.position.id', $positionB->id)
            ->assertJsonPath('data.manager.id', $manager->uuid)
            ->assertJsonPath('data.manager.employee_number', $manager->employee_number)
            ->assertJsonPath('data.manager.full_name', $manager->full_name);

        $this->assertDatabaseHas('employee_job_histories', [
            'employee_id' => $employee->id,
            'change_type' => 'promotion',
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'position_id' => $positionB->id,
            'manager_id' => $manager->id,
            'effective_date' => $futureDate,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
            'manager_id' => null,
        ]);
    }

    public function test_store_backdated_history_does_not_override_latest_effective_history(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionA = Position::factory()->create(['department_id' => $departmentA->id]);
        $positionB = Position::factory()->create(['department_id' => $departmentB->id]);
        $employee = Employee::factory()->create([
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'transfer',
                'branch_id' => $branchB->id,
                'department_id' => $departmentB->id,
                'position_id' => $positionB->id,
                'effective_date' => now()->subMonths(2)->toDateString(),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'position_id' => $positionB->id,
        ]);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'mutation',
                'branch_id' => $branchA->id,
                'department_id' => $departmentA->id,
                'position_id' => $positionA->id,
                'effective_date' => now()->subMonths(4)->toDateString(),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('employee_job_histories', [
            'employee_id' => $employee->id,
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'position_id' => $positionB->id,
        ]);
    }

    public function test_store_validates_change_type_relations_dates_and_notes(): void
    {
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionA = Position::factory()->create(['department_id' => $departmentA->id]);
        $positionB = Position::factory()->create(['department_id' => $departmentB->id]);
        $employee = Employee::factory()->create([
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
        ]);
        $trashedManager = Employee::factory()->create();
        $trashedManager->delete();
        $headers = $this->adminHeaders();
        $effectiveDate = now()->toDateString();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['change_type', 'effective_date']);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'invalid',
                'branch_id' => 999999,
                'department_id' => 999999,
                'position_id' => 999999,
                'manager_id' => '00000000-0000-0000-0000-000000000001',
                'effective_date' => 'not-a-date',
                'notes' => str_repeat('a', 1001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'change_type',
                'branch_id',
                'department_id',
                'position_id',
                'manager_id',
                'effective_date',
                'notes',
            ]);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'promotion',
                'manager_id' => $employee->uuid,
                'effective_date' => $effectiveDate,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.manager_id.0', 'Karyawan tidak dapat menjadi atasan bagi dirinya sendiri.');

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'promotion',
                'manager_id' => $trashedManager->uuid,
                'effective_date' => $effectiveDate,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id']);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'promotion',
                'department_id' => $departmentB->id,
                'position_id' => $positionA->id,
                'effective_date' => $effectiveDate,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position_id.0', 'Posisi yang dipilih tidak termasuk dalam departemen yang dipilih.');

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/job-histories", [
                'change_type' => 'mutation',
                'position_id' => $positionB->id,
                'effective_date' => $effectiveDate,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position_id.0', 'Posisi yang dipilih tidak termasuk dalam departemen yang dipilih.');

        $this->assertDatabaseCount('employee_job_histories', 0);
    }

    public function test_index_lists_histories_sorted_with_pagination_and_compact_relations(): void
    {
        $branch = Branch::factory()->create();
        $department = Department::factory()->create();
        $position = Position::factory()->create(['department_id' => $department->id]);
        $manager = Employee::factory()->create();
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();

        $older = EmployeeJobHistory::factory()->create([
            'employee_id' => $employee->id,
            'change_type' => 'hire',
            'effective_date' => '2025-01-01',
            'notes' => 'Awal',
        ]);
        $sameDateFirst = EmployeeJobHistory::factory()->create([
            'employee_id' => $employee->id,
            'change_type' => 'promotion',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'manager_id' => $manager->id,
            'effective_date' => '2025-06-01',
        ]);
        $sameDateSecond = EmployeeJobHistory::factory()->create([
            'employee_id' => $employee->id,
            'change_type' => 'transfer',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'manager_id' => $manager->id,
            'effective_date' => '2025-06-01',
        ]);
        EmployeeJobHistory::factory()->create([
            'employee_id' => $otherEmployee->id,
            'effective_date' => '2025-12-01',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/job-histories?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sameDateSecond->id)
            ->assertJsonPath('data.0.change_type', 'transfer')
            ->assertJsonPath('data.0.branch.id', $branch->id)
            ->assertJsonPath('data.0.branch.code', $branch->code)
            ->assertJsonPath('data.0.branch.name', $branch->name)
            ->assertJsonPath('data.0.department.id', $department->id)
            ->assertJsonPath('data.0.position.id', $position->id)
            ->assertJsonPath('data.0.manager.id', $manager->uuid)
            ->assertJsonPath('data.0.manager.employee_number', $manager->employee_number)
            ->assertJsonPath('data.0.manager.full_name', $manager->full_name)
            ->assertJsonStructure(['data' => [['id', 'change_type', 'effective_date', 'notes', 'created_at']]])
            ->assertJsonPath('meta.total', 3);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/job-histories?per_page=1&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.id', $sameDateFirst->id);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/job-histories?per_page=1&page=3")
            ->assertOk()
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.0.branch', null)
            ->assertJsonPath('data.0.manager', null);
    }

    public function test_update_only_corrects_notes_and_effective_date_then_resyncs_employee(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();
        $positionA = Position::factory()->create(['department_id' => $departmentA->id]);
        $positionB = Position::factory()->create(['department_id' => $departmentB->id]);
        $employee = Employee::factory()->create([
            'branch_id' => $branchA->id,
            'department_id' => $departmentA->id,
            'position_id' => $positionA->id,
        ]);
        $history = EmployeeJobHistory::factory()->create([
            'employee_id' => $employee->id,
            'change_type' => 'promotion',
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'position_id' => $positionB->id,
            'effective_date' => now()->addDay()->toDateString(),
            'notes' => 'Catatan lama',
        ]);
        $headers = $this->adminHeaders();
        $today = now()->toDateString();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/job-histories/{$history->id}", [
                'effective_date' => $today,
                'notes' => 'Catatan koreksi',
                'change_type' => 'demotion',
                'branch_id' => $branchA->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.change_type', 'promotion')
            ->assertJsonPath('data.effective_date', $today)
            ->assertJsonPath('data.notes', 'Catatan koreksi')
            ->assertJsonPath('data.branch.id', $branchB->id)
            ->assertJsonPath('data.department.id', $departmentB->id)
            ->assertJsonPath('data.position.id', $positionB->id);

        $this->assertDatabaseHas('employee_job_histories', [
            'id' => $history->id,
            'change_type' => 'promotion',
            'branch_id' => $branchB->id,
            'effective_date' => $today,
            'notes' => 'Catatan koreksi',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
            'position_id' => $positionB->id,
        ]);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/job-histories/{$history->id}", [
                'effective_date' => 'not-a-date',
                'notes' => str_repeat('a', 1001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['effective_date', 'notes']);
    }

    public function test_scoped_bindings_return_404_for_history_from_another_employee(): void
    {
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();
        $otherHistory = EmployeeJobHistory::factory()->create([
            'employee_id' => $otherEmployee->id,
            'notes' => 'Catatan asli',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/job-histories/{$otherHistory->id}", [
                'notes' => 'Tidak boleh berubah',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('employee_job_histories', [
            'id' => $otherHistory->id,
            'notes' => 'Catatan asli',
        ]);
    }
}
