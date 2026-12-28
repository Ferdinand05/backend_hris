<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class PositionControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_includes_compact_department_summary_and_sorts_by_name(): void
    {
        $department = Department::factory()->create(['name' => 'Keuangan']);
        Position::factory()->create(['name' => 'Staff B', 'department_id' => $department->id]);
        Position::factory()->create(['name' => 'Staff A', 'department_id' => $department->id]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/admin/positions');

        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Staff A')
            ->assertJsonPath('data.0.department.id', $department->id)
            ->assertJsonPath('data.0.department.code', $department->code)
            ->assertJsonPath('data.0.department.name', 'Keuangan')
            ->assertJsonPath('data.1.name', 'Staff B');
    }

    public function test_store_creates_position_with_defaults(): void
    {
        $department = Department::factory()->create();
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/positions', [
                'code' => 'POS-HR',
                'name' => 'HR Staff',
                'department_id' => $department->id,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'POS-HR')
            ->assertJsonPath('data.name', 'HR Staff')
            ->assertJsonPath('data.department_id', $department->id)
            ->assertJsonPath('data.level', 1)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.department.id', $department->id);

        $this->assertDatabaseHas('positions', [
            'code' => 'POS-HR',
            'department_id' => $department->id,
            'level' => 1,
            'is_active' => true,
        ]);
    }

    public function test_store_validates_position_fields_and_unique_code(): void
    {
        Position::factory()->create(['code' => 'POS-DUP']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/positions', [
                'code' => 'POS-DUP',
                'name' => '',
                'department_id' => 999999,
                'level' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'name', 'department_id', 'level']);
    }

    public function test_update_supports_partial_payload_and_ignores_own_code(): void
    {
        $position = Position::factory()->create([
            'code' => 'POS-OLD',
            'name' => 'Posisi Lama',
            'level' => 3,
        ]);
        Position::factory()->create(['code' => 'POS-OTHER']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/positions/{$position->id}", [
                'name' => 'Posisi Baru',
                'code' => 'POS-OLD',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Posisi Baru')
            ->assertJsonPath('data.code', 'POS-OLD')
            ->assertJsonPath('data.level', 3);

        $this->withHeaders($headers)
            ->putJson("/api/admin/positions/{$position->id}", [
                'code' => 'POS-OTHER',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_destroy_blocks_referenced_position_and_deletes_unused_position(): void
    {
        $usedPosition = Position::factory()->create();
        Employee::factory()->create(['position_id' => $usedPosition->id]);

        $unusedPosition = Position::factory()->create();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/positions/{$usedPosition->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Posisi tidak dapat dihapus karena masih digunakan oleh karyawan.');

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/positions/{$unusedPosition->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('positions', ['id' => $usedPosition->id]);
        $this->assertDatabaseMissing('positions', ['id' => $unusedPosition->id]);
    }
}
