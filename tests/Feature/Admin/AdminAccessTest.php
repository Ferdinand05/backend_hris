<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_guest_cannot_access_admin_routes(): void
    {
        $this->getJson('/api/admin/branches')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_employee_role_cannot_access_admin_routes(): void
    {
        $headers = $this->adminHeaders('employee');

        $this->withHeaders($headers)
            ->getJson('/api/admin/branches')
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki izin untuk mengakses fitur ini.');
    }

    #[DataProvider('allowedAdminRolesProvider')]
    public function test_allowed_admin_roles_can_access_admin_routes(string $role): void
    {
        $headers = $this->adminHeaders($role);

        $this->withHeaders($headers)
            ->getJson('/api/admin/branches')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedAdminRolesProvider(): array
    {
        return [
            'super admin' => ['super_admin'],
            'hr admin' => ['hr_admin'],
        ];
    }
}
