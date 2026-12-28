<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class BranchControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_paginates_and_sorts_branches_by_name(): void
    {
        Branch::factory()->create(['name' => 'Cabang Zeta', 'code' => 'BR-Z']);
        Branch::factory()->create(['name' => 'Cabang Alpha', 'code' => 'BR-A']);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/admin/branches?per_page=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Cabang Alpha')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_index_rejects_per_page_above_limit(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson('/api/admin/branches?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_store_creates_branch_with_defaults(): void
    {
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/branches', [
                'code' => 'BR-JKT',
                'name' => 'Cabang Jakarta',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'BR-JKT')
            ->assertJsonPath('data.name', 'Cabang Jakarta')
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null)
            ->assertJsonPath('data.geofence_radius_meters', 100)
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('branches', [
            'code' => 'BR-JKT',
            'name' => 'Cabang Jakarta',
            'geofence_radius_meters' => 100,
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
    }

    public function test_store_creates_branch_with_coordinates(): void
    {
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/branches', [
                'code' => 'BR-BDG',
                'name' => 'Cabang Bandung',
                'address' => 'Jl. Braga',
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'geofence_radius_meters' => 150,
                'timezone' => 'Asia/Jakarta',
                'is_active' => false,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.latitude', -6.9175)
            ->assertJsonPath('data.longitude', 107.6191)
            ->assertJsonPath('data.geofence_radius_meters', 150)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('branches', [
            'code' => 'BR-BDG',
            'geofence_radius_meters' => 150,
            'is_active' => false,
        ]);
    }

    public function test_store_validates_branch_fields_and_unique_code(): void
    {
        Branch::factory()->create(['code' => 'BR-DUP']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/branches', [
                'code' => 'BR-DUP',
                'name' => '',
                'latitude' => 91,
                'longitude' => -181,
                'geofence_radius_meters' => 9,
                'timezone' => 'Invalid/Zone',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'name', 'latitude', 'longitude', 'geofence_radius_meters', 'timezone']);
    }

    public function test_store_and_update_enforce_coordinate_pairing(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/branches', [
                'code' => 'BR-LAT',
                'name' => 'Cabang Latitude',
                'latitude' => -6.2,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->withHeaders($headers)
            ->postJson('/api/admin/branches', [
                'code' => 'BR-LNG',
                'name' => 'Cabang Longitude',
                'longitude' => 106.8,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $branch = Branch::factory()->create();

        $this->withHeaders($headers)
            ->putJson("/api/admin/branches/{$branch->id}", [
                'latitude' => -6.2,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);
    }

    public function test_update_supports_partial_payload_and_ignores_own_code(): void
    {
        $branch = Branch::factory()->create([
            'code' => 'BR-OLD',
            'name' => 'Nama Lama',
            'geofence_radius_meters' => 150,
            'timezone' => 'Asia/Makassar',
        ]);
        Branch::factory()->create(['code' => 'BR-OTHER']);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/branches/{$branch->id}", [
                'name' => 'Nama Baru',
                'code' => 'BR-OLD',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.code', 'BR-OLD')
            ->assertJsonPath('data.geofence_radius_meters', 150)
            ->assertJsonPath('data.timezone', 'Asia/Makassar');

        $this->withHeaders($headers)
            ->putJson("/api/admin/branches/{$branch->id}", [
                'code' => 'BR-OTHER',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_destroy_blocks_branch_referenced_by_employee_and_deletes_unused_branch(): void
    {
        $usedBranch = Branch::factory()->create();
        Employee::factory()->create(['branch_id' => $usedBranch->id]);

        $usedByTrashed = Branch::factory()->create();
        $trashedEmployee = Employee::factory()->create(['branch_id' => $usedByTrashed->id]);
        $trashedEmployee->delete();

        $unusedBranch = Branch::factory()->create();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/branches/{$usedBranch->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Cabang tidak dapat dihapus karena masih digunakan oleh karyawan.');

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/branches/{$usedByTrashed->id}")
            ->assertUnprocessable();

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/branches/{$unusedBranch->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('branches', ['id' => $usedBranch->id]);
        $this->assertDatabaseMissing('branches', ['id' => $unusedBranch->id]);
    }
}
