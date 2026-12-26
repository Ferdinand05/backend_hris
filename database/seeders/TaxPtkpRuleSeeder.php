<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxPtkpRuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();
        $rules = [
            ['ptkp_status' => 'TK/0', 'annual_amount' => 54000000, 'ter_category' => 'A', 'description' => 'Tidak Kawin, 0 tanggungan'],
            ['ptkp_status' => 'TK/1', 'annual_amount' => 58500000, 'ter_category' => 'A', 'description' => 'Tidak Kawin, 1 tanggungan'],
            ['ptkp_status' => 'TK/2', 'annual_amount' => 63000000, 'ter_category' => 'B', 'description' => 'Tidak Kawin, 2 tanggungan'],
            ['ptkp_status' => 'TK/3', 'annual_amount' => 67500000, 'ter_category' => 'B', 'description' => 'Tidak Kawin, 3 tanggungan'],
            ['ptkp_status' => 'K/0',  'annual_amount' => 58500000, 'ter_category' => 'A', 'description' => 'Kawin, 0 tanggungan'],
            ['ptkp_status' => 'K/1',  'annual_amount' => 63000000, 'ter_category' => 'B', 'description' => 'Kawin, 1 tanggungan'],
            ['ptkp_status' => 'K/2',  'annual_amount' => 67500000, 'ter_category' => 'B', 'description' => 'Kawin, 2 tanggungan'],
            ['ptkp_status' => 'K/3',  'annual_amount' => 72000000, 'ter_category' => 'C', 'description' => 'Kawin, 3 tanggungan'],
        ];

        foreach ($rules as $rule) {
            DB::table('tax_ptkp_rules')->updateOrInsert(
                ['ptkp_status' => $rule['ptkp_status']],
                array_merge($rule, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
