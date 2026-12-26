<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BpjsConfigSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();
        $configs = [
            ['program_code' => 'BPJS_KES', 'program_name' => 'BPJS Kesehatan',          'company_rate_percent' => 4.00, 'employee_rate_percent' => 1.00, 'salary_cap' => 12000000],
            ['program_code' => 'JHT',      'program_name' => 'Jaminan Hari Tua',        'company_rate_percent' => 3.70, 'employee_rate_percent' => 2.00, 'salary_cap' => null],
            ['program_code' => 'JP',       'program_name' => 'Jaminan Pensiun',         'company_rate_percent' => 2.00, 'employee_rate_percent' => 1.00, 'salary_cap' => 10547400],
            ['program_code' => 'JKK',      'program_name' => 'Jaminan Kecelakaan Kerja', 'company_rate_percent' => 0.24, 'employee_rate_percent' => 0.00, 'salary_cap' => null],
            ['program_code' => 'JKM',      'program_name' => 'Jaminan Kematian',        'company_rate_percent' => 0.30, 'employee_rate_percent' => 0.00, 'salary_cap' => null],
        ];

        foreach ($configs as $config) {
            DB::table('bpjs_configs')->updateOrInsert(
                ['program_code' => $config['program_code']],
                array_merge($config, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
