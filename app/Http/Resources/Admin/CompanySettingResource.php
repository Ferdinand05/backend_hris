<?php

namespace App\Http\Resources\Admin;

use App\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CompanySetting
 */
class CompanySettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: int, company_name: string, npwp: string|null, address: string|null, phone: string|null, email: string|null, logo_path: string|null, timezone: string, currency: string, payroll_cutoff_day: int, created_at: string|null, updated_at: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_name' => $this->company_name,
            'npwp' => $this->npwp,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'logo_path' => $this->logo_path,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'payroll_cutoff_day' => $this->payroll_cutoff_day,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
