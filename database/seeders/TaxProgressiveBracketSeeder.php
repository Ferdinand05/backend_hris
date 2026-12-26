<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxProgressiveBracketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();
        $brackets = [
            ['min_pkp' => 0,           'max_pkp' => 60000000,   'rate_percent' => 5.00],
            ['min_pkp' => 60000000,    'max_pkp' => 250000000,  'rate_percent' => 15.00],
            ['min_pkp' => 250000000,   'max_pkp' => 500000000,  'rate_percent' => 25.00],
            ['min_pkp' => 500000000,   'max_pkp' => 5000000000, 'rate_percent' => 30.00],
            ['min_pkp' => 5000000000,  'max_pkp' => null,       'rate_percent' => 35.00],
        ];

        foreach ($brackets as $bracket) {
            DB::table('tax_progressive_brackets')->updateOrInsert(
                ['min_pkp' => $bracket['min_pkp'], 'effective_year' => 2022],
                array_merge($bracket, ['effective_year' => 2022, 'created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
