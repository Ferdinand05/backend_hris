<?php

namespace Tests\Feature\Admin;

use App\Models\CompanySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class CompanySettingControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_get_returns_404_when_setting_is_not_configured(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson('/api/admin/company-settings')
            ->assertNotFound()
            ->assertJsonPath('message', 'Pengaturan perusahaan belum diatur.');
    }

    public function test_get_returns_company_setting(): void
    {
        $setting = CompanySetting::factory()->create([
            'id' => 1,
            'company_name' => 'PT Maju Jaya',
            'timezone' => 'Asia/Jakarta',
        ]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/admin/company-settings');

        $response->assertOk()
            ->assertJsonPath('data.id', $setting->id)
            ->assertJsonPath('data.company_name', 'PT Maju Jaya')
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.payroll_cutoff_day', 25);

        $this->assertNotNull($response->json('data.created_at'));
    }

    public function test_put_creates_setting_at_id_one_with_defaults(): void
    {
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->putJson('/api/admin/company-settings', [
                'company_name' => 'PT Baru',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.id', 1)
            ->assertJsonPath('data.company_name', 'PT Baru')
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.payroll_cutoff_day', 25);

        $this->assertDatabaseHas('company_settings', [
            'id' => 1,
            'company_name' => 'PT Baru',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'payroll_cutoff_day' => 25,
        ]);
    }

    public function test_put_updates_existing_setting_without_overwriting_omitted_fields(): void
    {
        CompanySetting::factory()->create([
            'id' => 1,
            'company_name' => 'PT Lama',
            'address' => 'Jl. Lama',
            'email' => 'lama@example.com',
            'payroll_cutoff_day' => 25,
        ]);
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->putJson('/api/admin/company-settings', [
                'company_name' => 'PT Baru',
                'payroll_cutoff_day' => 10,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.company_name', 'PT Baru')
            ->assertJsonPath('data.address', 'Jl. Lama')
            ->assertJsonPath('data.email', 'lama@example.com')
            ->assertJsonPath('data.payroll_cutoff_day', 10);

        $this->assertDatabaseCount('company_settings', 1);
        $this->assertDatabaseHas('company_settings', [
            'id' => 1,
            'company_name' => 'PT Baru',
            'address' => 'Jl. Lama',
            'payroll_cutoff_day' => 10,
        ]);
    }

    public function test_put_validates_company_setting_fields(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson('/api/admin/company-settings', [
                'company_name' => '',
                'email' => 'not-an-email',
                'timezone' => 'Invalid/Zone',
                'currency' => str_repeat('A', 11),
                'payroll_cutoff_day' => 32,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name', 'email', 'timezone', 'currency', 'payroll_cutoff_day']);

        $this->assertDatabaseCount('company_settings', 0);
    }
}
