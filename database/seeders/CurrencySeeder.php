<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::first() ?? Company::factory()->create();

        Currency::insert([
            [
                'company_id' => $company->id,
                'name' => 'Dólar Americano',
                'symbol' => 'USD',
                'exchange_rate' => 1,
                'is_base' => true,
                'created_at' => now('America/Caracas'),
                'updated_at' => now('America/Caracas'),
            ],
            [
                'company_id' => $company->id,
                'name' => 'Bolívar Venezolano',
                'symbol' => 'VES',
                'exchange_rate' => 36.5,
                'is_base' => false,
                'created_at' => now('America/Caracas'),
                'updated_at' => now('America/Caracas'),
            ],
        ]);
    }
}