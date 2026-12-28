<?php

namespace App\Models;

use Database\Factories\CompanySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $company_name
 * @property string|null $npwp
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $logo_path
 * @property string $timezone
 * @property string $currency
 * @property int $payroll_cutoff_day
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'company_name',
    'npwp',
    'address',
    'phone',
    'email',
    'logo_path',
    'timezone',
    'currency',
    'payroll_cutoff_day',
])]
class CompanySetting extends Model
{
    /** @use HasFactory<CompanySettingFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'Asia/Jakarta',
        'currency' => 'IDR',
        'payroll_cutoff_day' => 25,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payroll_cutoff_day' => 'integer',
        ];
    }
}
