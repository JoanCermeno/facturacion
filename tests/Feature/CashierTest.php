<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
class CashierTest extends TestCase
{
    use RefreshDatabase;

   #[Test]
    public function un_admin_puede_crear_un_cajero()
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'role' => 'admin',
            'companies_id' => $company->id,
        ]);
        /** @var User $admin */
        $response = $this->actingAs($admin)->postJson('/api/cashiers', [
            'name' => 'Juan Cajero',
            'email' => 'cajero@example.com',
            'password' => 'password123',
            'phone' => '123456789',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Cajero creado correctamente ✅',
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'cajero@example.com',
            'role' => 'cashier',
            'companies_id' => $company->id,
        ]);
    }

    #[Test]
    public function un_usuario_no_admin_no_puede_crear_cajeros()
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'role' => 'cashier',
            'companies_id' => $company->id,
        ]);
        /**
         * @var User $user
         */
        $response = $this->actingAs($user)->postJson('/api/cashiers', [
            'name' => 'Juanito',
            'email' => 'juanito@example.com',
            'password' => 'password123',
            'phone' => '123456789',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'Solo un admin puede crear cajeros.',
            ]);
    }

    #[Test]
    public function un_admin_sin_empresa_no_puede_crear_cajeros()
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'companies_id' => null,
        ]);
        /**
         * @var User $admin 
         */
        $response = $this->actingAs($admin)->postJson('/api/cashiers', [
            'name' => 'Pepe',
            'email' => 'pepe@example.com',
            'password' => 'password123',
            'phone' => '123456789',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'El admin no tiene una empresa asociada.',
            ]);
    }

    #[Test]
    public function un_admin_puede_listar_los_cajeros_de_su_empresa()
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'role' => 'admin',
            'companies_id' => $company->id,
        ]);

        $cashiers = User::factory()->count(3)->create([
            'role' => 'cashier',
            'companies_id' => $company->id,
        ]);
         /**
         * @var User $admin 
         */
        $response = $this->actingAs($admin)->getJson('/api/cashiers');

        $response->assertStatus(200)
            ->assertJsonCount(3); // 3 cajeros listados
    }
}
