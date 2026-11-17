<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    /**
     * Joan: único super admin del SaaS. Entra solo por el panel Filament (/admin);
     * no pertenece a ninguna empresa y no opera la API del POS.
     *
     * La credencial es de entorno local y vive únicamente aquí (no se documenta).
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'joan@admin.com'],
            [
                'name' => 'Joan',
                'password' => Hash::make('123'),
                'role' => 'admin',
                'company_id' => null,
            ]
        );

        // forceFill: is_superadmin queda fuera de $fillable a propósito
        // (nadie puede autoproclamarse super admin vía mass assignment).
        $user->forceFill(['is_superadmin' => true])->save();
    }
}
