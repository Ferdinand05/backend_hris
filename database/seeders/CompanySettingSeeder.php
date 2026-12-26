<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompanySettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('company_settings')->updateOrInsert(
            ['id' => 1],
            [
                'company_name' => 'PT Contoh Perusahaan Indonesia',
                'npwp' => null,
                'address' => 'Jakarta, Indonesia',
                'phone' => null,
                'email' => 'hr@example.com',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'payroll_cutoff_day' => 25,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
