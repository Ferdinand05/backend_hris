<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class DepartmentControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_includes_compact_parent_summary(): void
    {
        $parent = Department::factory()->create(['name' => 'Alpha']);
        Department::factory()->create(['name' => 'Beta', 'parent_id' => $parent->id]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/admin/departments');

        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Alpha')
            ->assertJsonPath('data.0.parent', null)
            ->assertJsonPath('data.1.name', 'Beta')
            ->assertJsonPath('data.1.parent.id', $parent->id)
            ->assertJsonPath('data.1.parent.code', $parent->code)
            ->assertJsonPath('data.1.parent.name', 'Alpha');
    }

    public function test_store_creates_department_with_parent_and_default_status(): void
    {
        $parent = Department::factory()->create();
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/departments', [
                'code' => 'DEPT-HR',
                'name' => 'Human Resource',
                'parent_id' => $parent->id,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'DEPT-HR')
            ->assertJsonPath('data.name', 'Human Resource')
            ->assertJsonPath('data.parent_id', $parent->id)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.parent.id', $parent->id);

        $this->assertDatabaseHas('departments', [
            'code' => 'DEPT-HR',
            'parent_id' => $parent->id,
            'is_active' => true,
        ]);
    }

    public function test_store_validates_required_fields_unique_code_and_parent_exists(): void
    {
        Department::factory()->create(['code' => 'DEPT-DUP']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/departments', [
                'code' => 'DEPT-DUP',
                'name' => '',
                'parent_id' => 999999,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'name', 'parent_id']);
    }

    public function test_update_rejects_self_parent_and_cycles(): void
    {
        $root = Department::factory()->create();
        $child = Department::factory()->create(['parent_id' => $root->id]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/departments/{$root->id}", [
                'parent_id' => $root->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.parent_id.0', 'Departemen tidak dapat menjadi induk bagi dirinya sendiri.');

        $this->withHeaders($headers)
            ->putJson("/api/admin/departments/{$root->id}", [
                'parent_id' => $child->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.parent_id.0', 'Departemen tidak boleh menjadi induk dari turunannya sendiri.');

        $this->assertDatabaseHas('departments', ['id' => $root->id, 'parent_id' => null]);
    }

    public function test_update_supports_partial_payload_and_ignores_own_code(): void
    {
        $parent = Department::factory()->create();
        $department = Department::factory()->create([
            'code' => 'DEPT-OLD',
            'name' => 'Nama Lama',
            'parent_id' => $parent->id,
        ]);
        Department::factory()->create(['code' => 'DEPT-OTHER']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/departments/{$department->id}", [
                'name' => 'Nama Baru',
                'code' => 'DEPT-OLD',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.code', 'DEPT-OLD')
            ->assertJsonPath('data.parent_id', $parent->id);

        $this->withHeaders($headers)
            ->putJson("/api/admin/departments/{$department->id}", [
                'code' => 'DEPT-OTHER',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_destroy_blocks_referenced_department_and_deletes_unused_department(): void
    {
        $withChild = Department::factory()->create();
        Department::factory()->create(['parent_id' => $withChild->id]);

        $withPosition = Department::factory()->create();
        Position::factory()->create(['department_id' => $withPosition->id]);

        $withTrashedEmployee = Department::factory()->create();
        $employee = Employee::factory()->create(['department_id' => $withTrashedEmployee->id]);
        $employee->delete();

        $unused = Department::factory()->create();
        $headers = $this->adminHeaders();

        foreach ([$withChild, $withPosition, $withTrashedEmployee] as $department) {
            $this->withHeaders($headers)
                ->deleteJson("/api/admin/departments/{$department->id}")
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Departemen tidak dapat dihapus karena masih digunakan oleh karyawan, posisi, atau memiliki sub-departemen.');
        }

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/departments/{$unused->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('departments', ['id' => $withChild->id]);
        $this->assertDatabaseHas('departments', ['id' => $withPosition->id]);
        $this->assertDatabaseHas('departments', ['id' => $withTrashedEmployee->id]);
        $this->assertDatabaseMissing('departments', ['id' => $unused->id]);
    }
}
