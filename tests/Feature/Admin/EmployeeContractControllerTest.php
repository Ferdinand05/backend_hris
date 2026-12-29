<?php

namespace Tests\Feature\Admin;

use App\Enums\ContractStatus;
use App\Models\Employee;
use App\Models\EmployeeContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class EmployeeContractControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_lists_contracts_sorted_and_filtered_by_status_with_pagination(): void
    {
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();

        $older = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-OLD',
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
            'status' => 'expired',
        ]);
        $sameDateFirst = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-ACTIVE-1',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'status' => 'active',
        ]);
        $sameDateSecond = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-ACTIVE-2',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'status' => 'active',
        ]);
        EmployeeContract::factory()->create([
            'employee_id' => $otherEmployee->id,
            'contract_number' => 'CTR-OTHER',
            'start_date' => '2026-01-01',
            'status' => 'active',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/contracts?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sameDateSecond->id)
            ->assertJsonPath('data.0.contract_number', 'CTR-ACTIVE-2')
            ->assertJsonPath('data.0.contract_type', 'pkwt')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('meta.total', 3);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/contracts?per_page=1&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.id', $sameDateFirst->id);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/contracts?per_page=1&page=3")
            ->assertOk()
            ->assertJsonPath('data.0.id', $older->id);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/contracts?status=active")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $sameDateSecond->id)
            ->assertJsonPath('data.1.id', $sameDateFirst->id);

        $this->withHeaders($headers)
            ->getJson("/api/admin/employees/{$employee->uuid}/contracts?status=invalid")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_store_creates_active_contract_renews_previous_contract_and_syncs_employment_status(): void
    {
        $employee = Employee::factory()->create(['employment_status' => 'probation']);
        $previousActive = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'active',
            'contract_type' => 'probation',
        ]);
        $previousExpired = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'expired',
            'contract_type' => 'pkwt',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => 'CTR-2026-001',
                'contract_type' => 'pkwt',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'document_path' => 'employees/contracts/ctr-2026-001.pdf',
                'notes' => 'Kontrak baru',
            ])
            ->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->uuid)
            ->assertJsonPath('data.contract_number', 'CTR-2026-001')
            ->assertJsonPath('data.contract_type', 'pkwt')
            ->assertJsonPath('data.start_date', '2026-01-01')
            ->assertJsonPath('data.end_date', '2026-12-31')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.document_path', 'employees/contracts/ctr-2026-001.pdf')
            ->assertJsonPath('data.notes', 'Kontrak baru');

        $this->assertDatabaseHas('employee_contracts', [
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-2026-001',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => 'contract',
        ]);
        $this->assertSame(ContractStatus::Renewed, $previousActive->refresh()->status);
        $this->assertSame(ContractStatus::Expired, $previousExpired->refresh()->status);
    }

    public function test_update_supports_partial_payload_activates_contract_and_validates_effective_dates(): void
    {
        $employee = Employee::factory()->create(['employment_status' => 'contract']);
        $previousActive = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'active',
            'contract_type' => 'pkwt',
        ]);
        $contract = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-UPD',
            'contract_type' => 'pkwt',
            'start_date' => '2026-02-01',
            'end_date' => '2027-02-01',
            'status' => 'expired',
        ]);
        $otherContract = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-EXISTING',
            'status' => 'expired',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$contract->id}", [
                'contract_number' => 'CTR-UPD',
                'notes' => 'Catatan diperbarui',
            ])
            ->assertOk()
            ->assertJsonPath('data.contract_number', 'CTR-UPD')
            ->assertJsonPath('data.notes', 'Catatan diperbarui')
            ->assertJsonPath('data.contract_type', 'pkwt')
            ->assertJsonPath('data.start_date', '2026-02-01')
            ->assertJsonPath('data.end_date', '2027-02-01')
            ->assertJsonPath('data.status', 'expired');

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$contract->id}", [
                'status' => 'active',
                'contract_type' => 'pkwtt',
                'end_date' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.contract_type', 'pkwtt')
            ->assertJsonPath('data.end_date', null);

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => 'permanent',
        ]);
        $this->assertSame(ContractStatus::Renewed, $previousActive->refresh()->status);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$contract->id}", [
                'contract_number' => $otherContract->contract_number,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_number']);

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$contract->id}", [
                'contract_type' => 'pkwt',
                'end_date' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.end_date.0', 'Tanggal selesai wajib diisi untuk kontrak PKWT.');

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$contract->id}", [
                'contract_type' => 'pkwt',
                'start_date' => '2026-05-01',
                'end_date' => '2026-04-30',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.end_date.0', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
    }

    public function test_store_validates_required_fields_enums_unique_number_and_end_date_rules(): void
    {
        $employee = Employee::factory()->create(['employment_status' => 'probation']);
        EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'contract_number' => 'CTR-DUP',
            'status' => 'expired',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_number', 'contract_type', 'start_date']);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => 'CTR-DUP',
                'contract_type' => 'invalid',
                'start_date' => 'not-a-date',
                'status' => 'invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_number', 'contract_type', 'start_date', 'status']);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => str_repeat('A', 51),
                'contract_type' => 'pkwtt',
                'start_date' => '2026-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_number']);

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => 'CTR-PKWT-NO-END',
                'contract_type' => 'pkwt',
                'start_date' => '2026-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.end_date.0', 'Tanggal selesai wajib diisi untuk kontrak PKWT.');

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => 'CTR-PKWT-BAD-RANGE',
                'contract_type' => 'pkwt',
                'start_date' => '2026-01-01',
                'end_date' => '2025-12-31',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.end_date.0', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');

        $this->withHeaders($headers)
            ->postJson("/api/admin/employees/{$employee->uuid}/contracts", [
                'contract_number' => 'CTR-PKWTT',
                'contract_type' => 'pkwtt',
                'start_date' => '2026-01-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.contract_type', 'pkwtt')
            ->assertJsonPath('data.end_date', null)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => 'permanent',
        ]);
    }

    public function test_destroy_blocks_active_contract_and_deletes_non_active_contract(): void
    {
        $employee = Employee::factory()->create();
        $active = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'active',
        ]);
        $expired = EmployeeContract::factory()->create([
            'employee_id' => $employee->id,
            'status' => 'expired',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}/contracts/{$active->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('employee_contracts', ['id' => $active->id]);

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}/contracts/{$expired->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('employee_contracts', ['id' => $expired->id]);
    }

    public function test_scoped_bindings_return_404_for_contract_from_another_employee(): void
    {
        $employee = Employee::factory()->create();
        $otherEmployee = Employee::factory()->create();
        $otherContract = EmployeeContract::factory()->create([
            'employee_id' => $otherEmployee->id,
            'status' => 'expired',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/employees/{$employee->uuid}/contracts/{$otherContract->id}", [
                'notes' => 'Tidak boleh berubah',
            ])
            ->assertNotFound();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/employees/{$employee->uuid}/contracts/{$otherContract->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('employee_contracts', [
            'id' => $otherContract->id,
            'notes' => $otherContract->notes,
        ]);
    }
}
