<?php

use App\Models\CashRegister;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Department;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Contexto POS mínimo: empresa con moneda base, cajero con caja abierta,
 * método de pago y un producto con stock. Devuelve también el payload base.
 */
function bootPosContext(): array
{
    $company = Company::factory()->create([
        'invoice_sequence' => 100,
        'auto_code_products' => true,
    ]);

    $user = User::factory()->create([
        'company_id' => $company->id,
        'role' => 'cashier',
    ]);

    $base = Currency::factory()->create([
        'company_id' => $company->id,
        'is_base' => true,
        'exchange_rate' => 1,
    ]);

    $paymentMethod = PaymentMethod::factory()->create([
        'company_id' => $company->id,
        'currency_id' => $base->id,
        'status' => 'activo',
        'requires_reference' => false,
    ]);

    $department = Department::factory()->create(['company_id' => $company->id]);

    $product = Product::factory()->create([
        'company_id' => $company->id,
        'department_id' => $department->id,
        'currency_id' => $base->id,
        'stock' => 50,
        'cost' => 10.00,
    ]);

    $register = CashRegister::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'status' => 'open',
    ]);

    return [$company, $user, $base, $paymentMethod, $product, $register];
}

function salePayload($register, $product, $paymentMethod, array $overrides = []): array
{
    return array_merge([
        'cash_register_id' => $register->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2],
        ],
        'payments' => [
            ['payment_method_id' => $paymentMethod->id, 'amount' => 20.00],
        ],
    ], $overrides);
}

test('un cajero puede facturar a credito con cliente y fecha de vencimiento', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $dueDate = now()->addDays(30)->toDateString();

    $payload = salePayload($register, $product, $pm, [
        'payment_type' => 'credito',
        'customer_id' => $customer->id,
        'due_date' => $dueDate,
    ]);
    unset($payload['payments']);

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(201)
        ->assertJsonPath('sale.payment_type', 'credito')
        ->assertJsonPath('sale.due_date', $dueDate);

    $sale = Sale::first();

    expect($sale->payment_type)->toBe('credito')
        ->and($sale->due_date->toDateString())->toBe($dueDate)
        ->and($sale->currency_id)->toBe($base->id)
        ->and($sale->credit_status)->toBe('pendiente');

    // Una venta a crédito no registra pagos iniciales
    $this->assertDatabaseCount('sale_payments', 0);

    // El stock se descuenta igual que en contado
    $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 48]);
});

test('una venta a credito exige cliente', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $dueDate = now()->addDays(30)->toDateString();

    $payload = salePayload($register, $product, $pm, [
        'payment_type' => 'credito',
        'due_date' => $dueDate,
    ]);
    unset($payload['payments']);

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id']);

    $this->assertDatabaseCount('sales', 0);
});

test('una venta a credito exige fecha de vencimiento', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $customer = Customer::factory()->create(['company_id' => $company->id]);

    $payload = salePayload($register, $product, $pm, [
        'payment_type' => 'credito',
        'customer_id' => $customer->id,
    ]);
    unset($payload['payments']);

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['due_date']);

    $this->assertDatabaseCount('sales', 0);
});

test('una venta a credito no acepta pagos iniciales', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $customer = Customer::factory()->create(['company_id' => $company->id]);

    $payload = salePayload($register, $product, $pm, [
        'payment_type' => 'credito',
        'customer_id' => $customer->id,
        'due_date' => now()->addDays(30)->toDateString(),
    ]); // conserva payments

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payments']);

    $this->assertDatabaseCount('sales', 0);
});

test('una venta de contado sigue exigiendo pagos (comportamiento previo intacto)', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();

    $payload = salePayload($register, $product, $pm);
    unset($payload['payments']);

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payments']);
});

test('una venta sin payment_type queda como contado (compatibilidad)', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();

    $this->actingAs($user)
        ->postJson('/api/sales', salePayload($register, $product, $pm))
        ->assertStatus(201)
        ->assertJsonPath('sale.payment_type', 'contado');

    $this->assertDatabaseHas('sales', ['payment_type' => 'contado', 'due_date' => null]);
});

test('un pago con metodo que requiere referencia la exige', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $pm->update(['requires_reference' => true]);

    $this->actingAs($user)
        ->postJson('/api/sales', salePayload($register, $product, $pm))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payments.0.reference']);

    $this->assertDatabaseCount('sales', 0);
});

test('un pago con metodo que requiere referencia acepta 4 digitos y los guarda', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $pm->update(['requires_reference' => true]);

    $payload = salePayload($register, $product, $pm);
    $payload['payments'][0]['reference'] = '1234';

    $this->actingAs($user)
        ->postJson('/api/sales', $payload)
        ->assertStatus(201);

    $this->assertDatabaseHas('sale_payments', ['reference' => '1234']);
});

test('la referencia debe ser exactamente 4 digitos', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();
    $pm->update(['requires_reference' => true]);

    foreach (['12', '12345', 'abcd'] as $reference) {
        $payload = salePayload($register, $product, $pm);
        $payload['payments'][0]['reference'] = $reference;

        $this->actingAs($user)
            ->postJson('/api/sales', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payments.0.reference']);
    }

    $this->assertDatabaseCount('sales', 0);
});

test('un metodo que no requiere referencia permite pagar sin ella', function () {
    [$company, $user, $base, $pm, $product, $register] = bootPosContext();

    $this->actingAs($user)
        ->postJson('/api/sales', salePayload($register, $product, $pm))
        ->assertStatus(201);

    $this->assertDatabaseHas('sale_payments', ['reference' => null]);
});
