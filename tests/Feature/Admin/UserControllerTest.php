<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_searches_filters_sorts_and_includes_employee_summary(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Utama',
            'email' => 'admin@example.com',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $alice = User::factory()->create([
            'name' => 'Alice Employee',
            'email' => 'alice@example.com',
            'role' => 'employee',
            'is_active' => true,
        ]);
        Employee::factory()->create([
            'user_id' => $alice->id,
            'employee_number' => 'EMP-U1',
            'full_name' => 'Alice Karyawan',
        ]);
        $budi = User::factory()->create([
            'name' => 'Budi HR',
            'email' => 'budi@example.com',
            'role' => 'hr_admin',
            'is_active' => false,
        ]);
        User::factory()->create([
            'name' => 'Citra Employee',
            'email' => 'citra@example.com',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.name', 'Admin Utama')
            ->assertJsonPath('data.1.name', 'Alice Employee')
            ->assertJsonPath('data.2.name', 'Budi HR')
            ->assertJsonPath('data.3.name', 'Citra Employee');

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?search=alice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alice->id)
            ->assertJsonPath('data.0.employee.id', Employee::query()->where('user_id', $alice->id)->value('uuid'))
            ->assertJsonPath('data.0.employee.employee_number', 'EMP-U1')
            ->assertJsonPath('data.0.employee.full_name', 'Alice Karyawan');

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?search=budi@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id)
            ->assertJsonPath('data.0.employee', null);

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?role=hr_admin')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id);

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?is_active=false')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id);

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id);

        $this->withHeaders($headers)
            ->getJson('/api/admin/users?is_active=true&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_store_creates_user_and_links_unlinked_employee(): void
    {
        $employee = Employee::factory()->create(['user_id' => null]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->postJson('/api/admin/users', [
                'name' => 'Siti Aminah',
                'email' => 'siti@example.com',
                'password' => 'secret-password',
                'role' => 'employee',
                'employee_id' => $employee->uuid,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Siti Aminah')
            ->assertJsonPath('data.email', 'siti@example.com')
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.employee.id', $employee->uuid)
            ->assertJsonPath('data.employee.employee_number', $employee->employee_number)
            ->assertJsonPath('data.employee.full_name', $employee->full_name);

        $this->assertArrayNotHasKey('password', $response->json('data'));

        $user = User::query()->where('email', 'siti@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertSame($user->id, $employee->fresh()->user_id);
    }

    public function test_store_creates_user_without_employee_and_defaults_is_active(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/users', [
                'name' => 'Tanpa Karyawan',
                'email' => 'tanpa@example.com',
                'password' => 'secret-password',
                'role' => 'employee',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.employee', null);
    }

    public function test_store_validates_fields_and_employee_availability(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);
        $otherUser = User::factory()->create();
        $linkedEmployee = Employee::factory()->create(['user_id' => $otherUser->id]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/users', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);

        $this->withHeaders($headers)
            ->postJson('/api/admin/users', [
                'name' => 'Valid Name',
                'email' => 'existing@example.com',
                'password' => 'short',
                'role' => 'manager',
                'employee_id' => $linkedEmployee->uuid,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'role', 'employee_id'])
            ->assertJsonPath('errors.employee_id.0', 'Karyawan yang dipilih sudah tertaut ke akun lain.');

        $this->assertDatabaseMissing('users', ['email' => 'existing@example.com', 'name' => 'Valid Name']);
    }

    public function test_soft_deleted_employee_cannot_be_linked_to_user(): void
    {
        $trashed = Employee::factory()->create();
        $trashed->delete();
        $target = User::factory()->create();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/admin/users', [
                'name' => 'Tidak Valid',
                'email' => 'tidak-valid@example.com',
                'password' => 'secret-password',
                'role' => 'employee',
                'employee_id' => $trashed->uuid,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id']);

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'employee_id' => $trashed->uuid,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id']);

        $this->assertDatabaseMissing('users', ['email' => 'tidak-valid@example.com']);
    }

    public function test_update_supports_partial_payload_and_password_handling(): void
    {
        $target = User::factory()->create([
            'name' => 'Nama Lama',
            'email' => 'target@example.com',
            'password' => 'old-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'name' => 'Nama Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.email', 'target@example.com')
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue(Hash::check('old-password', $target->fresh()->password));

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'password' => null,
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('old-password', $target->fresh()->password));

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'password' => '',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('old-password', $target->fresh()->password));

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'password' => 'new-password',
            ])
            ->assertOk();

        $fresh = $target->fresh();
        $this->assertTrue(Hash::check('new-password', $fresh->password));
        $this->assertFalse(Hash::check('old-password', $fresh->password));
    }

    public function test_update_moves_and_unlinks_employee_and_rejects_employee_owned_by_another_user(): void
    {
        $target = User::factory()->create();
        $currentEmployee = Employee::factory()->create(['user_id' => $target->id]);
        $newEmployee = Employee::factory()->create(['user_id' => null]);
        $otherUser = User::factory()->create();
        $otherEmployee = Employee::factory()->create(['user_id' => $otherUser->id]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'employee_id' => $currentEmployee->uuid,
            ])
            ->assertOk()
            ->assertJsonPath('data.employee.id', $currentEmployee->uuid);

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'employee_id' => $otherEmployee->uuid,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.employee_id.0', 'Karyawan yang dipilih sudah tertaut ke akun lain.');

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'employee_id' => $newEmployee->uuid,
            ])
            ->assertOk()
            ->assertJsonPath('data.employee.id', $newEmployee->uuid);

        $this->assertNull($currentEmployee->fresh()->user_id);
        $this->assertSame($target->id, $newEmployee->fresh()->user_id);

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'name' => 'Tetap Tertaut',
            ])
            ->assertOk()
            ->assertJsonPath('data.employee.id', $newEmployee->uuid);

        $this->assertSame($target->id, $newEmployee->fresh()->user_id);

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$target->id}", [
                'employee_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.employee', null);

        $this->assertNull($newEmployee->fresh()->user_id);
        $this->assertSame($otherUser->id, $otherEmployee->fresh()->user_id);
    }

    public function test_update_rejects_self_deactivation_with_422(): void
    {
        $actor = User::factory()->create([
            'name' => 'Admin Lama',
            'role' => 'hr_admin',
            'is_active' => true,
        ]);
        $actor->createToken('api-token');
        $headers = $this->bearerHeaders($actor);

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$actor->id}", [
                'name' => 'Admin Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Admin Baru');

        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$actor->id}", [
                'is_active' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active'])
            ->assertJsonPath('errors.is_active.0', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

        $this->assertTrue($actor->fresh()->is_active);
        $this->assertSame(2, $actor->tokens()->count());
    }

    public function test_update_deactivating_user_revokes_all_tokens_without_touching_actor_tokens(): void
    {
        $actor = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $actorHeaders = $this->bearerHeaders($actor);
        $target = User::factory()->create(['is_active' => true]);
        $target->createToken('api-token');
        $target->createToken('api-token');

        $this->withHeaders($actorHeaders)
            ->putJson("/api/admin/users/{$target->id}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($target->fresh()->is_active);
        $this->assertSame(0, $target->tokens()->count());
        $this->assertSame(1, $actor->tokens()->count());
    }

    public function test_reset_password_validates_password_and_revokes_all_tokens(): void
    {
        $target = User::factory()->create([
            'password' => 'old-password',
            'is_active' => true,
        ]);
        $target->createToken('api-token');
        $target->createToken('api-token');
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson("/api/admin/users/{$target->id}/reset-password", [
                'password' => 'new-password',
                'password_confirmation' => 'different-password',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Konfirmasi password tidak cocok.');

        $this->withHeaders($headers)
            ->postJson("/api/admin/users/{$target->id}/reset-password", [
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Password minimal 8 karakter.');

        $this->assertSame(2, $target->tokens()->count());
        $this->assertTrue(Hash::check('old-password', $target->fresh()->password));

        $this->withHeaders($headers)
            ->postJson("/api/admin/users/{$target->id}/reset-password", [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertNoContent();

        $fresh = $target->fresh();
        $this->assertTrue(Hash::check('new-password', $fresh->password));
        $this->assertFalse(Hash::check('old-password', $fresh->password));
        $this->assertSame(0, $target->tokens()->count());
    }
}
