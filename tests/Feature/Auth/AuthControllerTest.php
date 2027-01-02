<?php

namespace Tests\Feature\Auth;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'secret-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', $user->name)
            ->assertJsonPath('data.user.email', 'employee@example.com')
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.user.is_active', true);

        $this->assertIsString($response->json('data.token'));
        $this->assertNotSame('', $response->json('data.token'));
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'api-token',
        ]);
    }

    public function test_login_rejects_invalid_credentials_with_generic_message(): void
    {
        User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'correct-password',
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau password yang Anda masukkan salah.');

        $this->postJson('/api/auth/login', [
            'email' => 'missing@example.com',
            'password' => 'correct-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau password yang Anda masukkan salah.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_case_sensitive_for_email(): void
    {
        User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'secret-password',
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'Employee@Example.com',
            'password' => 'secret-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau password yang Anda masukkan salah.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_inactive_user(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.com',
            'password' => 'secret-password',
            'is_active' => false,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'inactive@example.com',
            'password' => 'secret-password',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Akun Anda tidak aktif. Silakan hubungi HR untuk bantuan.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_login_validates_required_fields_and_email_format(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.')
            ->assertJsonPath('errors.password.0', 'Password wajib diisi.');

        $this->postJson('/api/auth/login', [
            'email' => 'not-an-email',
            'password' => 'secret-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'Format email tidak valid.');
    }

    public function test_login_revokes_previous_tokens_before_issuing_new_token(): void
    {
        User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'secret-password',
            'is_active' => true,
        ]);

        $firstToken = $this->postJson('/api/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'secret-password',
        ])->assertOk()->json('data.token');

        $secondToken = $this->postJson('/api/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'secret-password',
        ])->assertOk()->json('data.token');

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($firstToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');

        $this->app['auth']->forgetGuards();
        $this->withToken($secondToken)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'employee@example.com');
    }

    public function test_login_is_rate_limited_after_six_attempts(): void
    {
        User::factory()->create([
            'email' => 'limited@example.com',
            'password' => 'correct-password',
            'is_active' => true,
        ]);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'limited@example.com',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'limited@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429)
            ->assertJsonPath('message', 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.');
    }

    public function test_authenticated_user_can_fetch_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'hr@example.com',
            'role' => 'hr_admin',
            'is_active' => true,
        ]);
        $token = $user->createToken('api-token')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', $user->name)
            ->assertJsonPath('data.email', 'hr@example.com')
            ->assertJsonPath('data.role', 'hr_admin')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.last_login_at', null);

        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    public function test_me_includes_employee_branch_department_position_with_typed_branch_fields(): void
    {
        $user = User::factory()->create([
            'role' => 'employee',
            'is_active' => true,
        ]);
        $branch = Branch::factory()->create([
            'latitude' => -6.2,
            'longitude' => 106.8,
            'geofence_radius_meters' => 150,
        ]);
        $department = Department::factory()->create();
        $position = Position::factory()->create();
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
        ]);
        $token = $user->createToken('api-token')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.employee.id', $employee->uuid)
            ->assertJsonPath('data.employee.branch.id', $branch->id)
            ->assertJsonPath('data.employee.branch.geofence_radius_meters', 150)
            ->assertJsonPath('data.employee.department.id', $department->id)
            ->assertJsonPath('data.employee.position.id', $position->id);

        $this->assertIsFloat($response->json('data.employee.branch.latitude'));
        $this->assertIsFloat($response->json('data.employee.branch.longitude'));
        $this->assertIsInt($response->json('data.employee.branch.geofence_radius_meters'));
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_expired_token_is_rejected_after_twelve_hours(): void
    {
        $user = User::factory()->create([
            'email' => 'employee@example.com',
            'is_active' => true,
        ]);
        $token = $user->createToken('api-token')->plainTextToken;

        $this->travel(11)->hours();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->hours();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create([
            'email' => 'employee@example.com',
            'is_active' => true,
        ]);
        $token = $user->createToken('api-token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }
}
