<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxTerBracketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();
        $brackets = [
            // Kategori A (contoh lapisan awal)
            ['ter_category' => 'A', 'min_gross' => 0,        'max_gross' => 5400000,  'rate_percent' => 0.00],
            ['ter_category' => 'A', 'min_gross' => 5400001,  'max_gross' => 5650000,  'rate_percent' => 0.25],
            ['ter_category' => 'A', 'min_gross' => 5650001,  'max_gross' => 5950000,  'rate_percent' => 0.50],
            ['ter_category' => 'A', 'min_gross' => 5950001,  'max_gross' => 6300000,  'rate_percent' => 0.75],
            ['ter_category' => 'A', 'min_gross' => 6300001,  'max_gross' => 6750000,  'rate_percent' => 1.00],

            // Kategori B (contoh lapisan awal)
            ['ter_category' => 'B', 'min_gross' => 0,        'max_gross' => 6200000,  'rate_percent' => 0.00],
            ['ter_category' => 'B', 'min_gross' => 6200001,  'max_gross' => 6500000,  'rate_percent' => 0.25],
            ['ter_category' => 'B', 'min_gross' => 6500001,  'max_gross' => 6850000,  'rate_percent' => 0.50],

            // Kategori C (contoh lapisan awal)
            ['ter_category' => 'C', 'min_gross' => 0,        'max_gross' => 6600000,  'rate_percent' => 0.00],
            ['ter_category' => 'C', 'min_gross' => 6600001,  'max_gross' => 6950000,  'rate_percent' => 0.25],
            ['ter_category' => 'C', 'min_gross' => 6950001,  'max_gross' => 7350000,  'rate_percent' => 0.50],
        ];

        foreach ($brackets as $bracket) {
            DB::table('tax_ter_brackets')->updateOrInsert(
                [
                    'ter_category' => $bracket['ter_category'],
                    'effective_year' => 2024,
                    'min_gross' => $bracket['min_gross'],
                ],
                array_merge($bracket, ['effective_year' => 2024, 'created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
