<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private function registerRoleProtectedRoute(string $roles = 'super_admin,hr_admin,manager'): void
    {
        Route::middleware(['auth:sanctum', "role:{$roles}"])
            ->get('/api/test-role-protected', fn () => response()->json(['message' => 'allowed']));
    }

    /**
     * @return array<string, string>
     */
    private function authorizationHeader(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('api-token')->plainTextToken];
    }

    #[DataProvider('allowedRolesProvider')]
    public function test_role_middleware_allows_listed_roles(string $role): void
    {
        $this->registerRoleProtectedRoute();

        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);

        $this->withHeaders($this->authorizationHeader($user))
            ->getJson('/api/test-role-protected')
            ->assertOk()
            ->assertJsonPath('message', 'allowed');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedRolesProvider(): array
    {
        return [
            'super admin' => ['super_admin'],
            'hr admin' => ['hr_admin'],
            'manager' => ['manager'],
        ];
    }

    public function test_role_middleware_forbids_unlisted_role(): void
    {
        $this->registerRoleProtectedRoute();

        $user = User::factory()->create([
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withHeaders($this->authorizationHeader($user))
            ->getJson('/api/test-role-protected')
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki izin untuk mengakses fitur ini.');
    }

    public function test_super_admin_does_not_bypass_explicit_role_list(): void
    {
        $this->registerRoleProtectedRoute('hr_admin');

        $user = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->withHeaders($this->authorizationHeader($user))
            ->getJson('/api/test-role-protected')
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki izin untuk mengakses fitur ini.');
    }

    public function test_guest_cannot_access_role_protected_route(): void
    {
        $this->registerRoleProtectedRoute();

        $this->getJson('/api/test-role-protected')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }
}
