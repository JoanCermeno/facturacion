<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\Seeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\PriceTypesSeeder;
//seeder para la empresa
use Database\Seeders\CompanySeeder;
use Database\Seeders\ProductsSeeder;
//seeder para los métodos de pago
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\CustomerSeeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        // Super admin del SaaS (Joan) — único con acceso al panel Filament
        $this->call(SuperAdminSeeder::class);

        // companias seeder
        $this->call(CompanySeeder::class);

        User::firstOrCreate(
        ['email' => 'user@user.com'],
        [
            'name' => 'Usuario de ejemplo',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'company_id' => 1,
        ]
    );
        // Monedas de la empresa seeder
        $this->call(CurrencySeeder::class);
        // tipos de precios seeder
        $this->call(PriceTypesSeeder::class);
        // productos seeder
        $this->call(ProductsSeeder::class);
        // precios de productos seeder
        $this->call(ProductPricesSeeder::class);
        $this->call(PaymentMethodSeeder::class);
        $this->call(CustomerSeeder::class);

    }
}
