<?php

use App\Models\CashRegister;
use App\Models\Company;
use App\Models\CreditPayment;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Department;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Contexto de abonos: empresa con $ (base) y Bs (tasa 40, 1 $ = 40 Bs),
 * cajero con caja abierta, un método de pago por moneda, producto y cliente.
 */
function bootAbonosContext(): array
{
    $company = Company::factory()->create([
        'invoice_sequence' => 100,
        'auto_code_products' => true,
    ]);

    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'cashier']);

    $usd = Currency::factory()->create([
        'company_id' => $company->id,
        'name' => 'Dólar',
        'symbol' => '$',
        'is_base' => true,
        'exchange_rate' => 1,
        'conversion_type' => 'multiply',
    ]);

    $bs = Currency::factory()->create([
        'company_id' => $company->id,
        'name' => 'Bolívar',
        'symbol' => 'Bs',
        'is_base' => false,
        'exchange_rate' => 40,
        'conversion_type' => 'multiply',
    ]);

    $pmUsd = PaymentMethod::factory()->create([
        'company_id' => $company->id,
        'currency_id' => $usd->id,
        'status' => 'activo',
        'requires_reference' => false,
    ]);

    $pmBs = PaymentMethod::factory()->create([
        'company_id' => $company->id,
        'currency_id' => $bs->id,
        'status' => 'activo',
        'requires_reference' => false,
    ]);

    $department = Department::factory()->create(['company_id' => $company->id]);

    $product = Product::factory()->create([
        'company_id' => $company->id,
        'department_id' => $department->id,
        'currency_id' => $usd->id,
        'stock' => 500,
        'cost' => 10.00,
    ]);

    $register = CashRegister::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'status' => 'open',
    ]);

    $customer = Customer::factory()->create(['company_id' => $company->id]);

    return compact('company', 'user', 'usd', 'bs', 'pmUsd', 'pmBs', 'product', 'register', 'customer');
}

/** Fecha (Y-m-d) en hora de Caracas, desplazada $offset días. */
function abonoDay(int $offset = 0): string
{
    return now('America/Caracas')->addDays($offset)->toDateString();
}

/**
 * Crea una venta a crédito por la API y fija su total y antigüedad,
 * para que las pruebas no dependan de la lista de precios.
 * $opts: customer (Customer), daysAgo (int).
 */
function abonoCreditSale($test, array $ctx, float $total, array $opts = []): Sale
{
    $customer = $opts['customer'] ?? $ctx['customer'];

    $test->actingAs($ctx['user'])->postJson('/api/sales', [
        'cash_register_id' => $ctx['register']->id,
        'payment_type' => 'credito',
        'customer_id' => $customer->id,
        'due_date' => abonoDay(30),
        'items' => [['product_id' => $ctx['product']->id, 'quantity' => 1]],
    ])->assertStatus(201);

    $id = Sale::query()->latest('id')->firstOrFail()->id;

    Sale::whereKey($id)->update([
        'total' => $total,
        'created_at' => now()->subDays($opts['daysAgo'] ?? 0),
    ]);

    return Sale::findOrFail($id);
}

/** POST /api/credit-payments con valores por defecto en $ para el cliente del contexto. */
function abonoPost($test, array $ctx, array $payload)
{
    return $test->actingAs($ctx['user'])->postJson('/api/credit-payments', array_merge([
        'customer_id' => $ctx['customer']->id,
        'currency_id' => $ctx['usd']->id,
        'payment_method_id' => $ctx['pmUsd']->id,
    ], $payload));
}

function abonoSaleIds($response): array
{
    return collect($response->json('data'))->pluck('id')->sort()->values()->all();
}

test('un abono en moneda base se aplica a la factura elegida', function () {
    $ctx = bootAbonosContext();
    $sale = abonoCreditSale($this, $ctx, 240.00);

    $data = abonoPost($this, $ctx, [
        'amount' => 100.00,
        'allocations' => [['sale_id' => $sale->id, 'amount' => 100.00]],
    ])->assertStatus(201)->json('data');

    expect($data['amount_in_base'])->toEqual(100)
        ->and($data['allocations'][0]['sale_id'])->toBe($sale->id)
        ->and($data['allocations'][0]['amount_applied'])->toEqual(100)
        ->and($data['allocations'][0]['balance_after'])->toEqual(140)
        ->and($data['allocations'][0]['status_after'])->toBe('parcial');

    $this->assertDatabaseCount('credit_payment_applications', 1);
});

test('un abono en bolivares se convierte a la tasa del dia y la registra', function () {
    $ctx = bootAbonosContext();
    $sale = abonoCreditSale($this, $ctx, 240.00);

    $data = abonoPost($this, $ctx, [
        'currency_id' => $ctx['bs']->id,
        'payment_method_id' => $ctx['pmBs']->id,
        'amount' => 4000.00, // 4000 Bs / 40 = 100 $
        'allocations' => [['sale_id' => $sale->id, 'amount' => 100.00]],
    ])->assertStatus(201)->json('data');

    $payment = CreditPayment::firstOrFail();

    expect($payment->amount)->toEqual(4000)
        ->and($payment->exchange_rate)->toEqual(40)
        ->and($payment->amount_in_base)->toEqual(100)
        ->and($data['allocations'][0]['balance_after'])->toEqual(140);
});

test('sin allocations el abono se reparte por fecha de creacion (FIFO)', function () {
    $ctx = bootAbonosContext();
    $s1 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 1]);
    $s2 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 3]); // la mas antigua
    $s3 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 2]);

    $data = abonoPost($this, $ctx, ['amount' => 200])->assertStatus(201)->json('data');

    $allocations = collect($data['allocations']);

    expect($allocations->pluck('sale_id')->all())->toBe([$s2->id, $s3->id])
        ->and($allocations->pluck('status_after')->unique()->all())->toBe(['pagada'])
        ->and($s1->fresh()->credit_status)->toBe('pendiente');
});

test('un abono que no cubre la segunda factura la deja parcial', function () {
    $ctx = bootAbonosContext();
    $old = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 5]);
    $new = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 1]);

    $data = abonoPost($this, $ctx, ['amount' => 150])->assertStatus(201)->json('data');

    expect($data['allocations'])->toHaveCount(2)
        ->and($data['allocations'][0]['sale_id'])->toBe($old->id)
        ->and($data['allocations'][0]['status_after'])->toBe('pagada')
        ->and($data['allocations'][1]['sale_id'])->toBe($new->id)
        ->and($data['allocations'][1]['amount_applied'])->toEqual(50)
        ->and($data['allocations'][1]['balance_after'])->toEqual(50)
        ->and($data['allocations'][1]['status_after'])->toBe('parcial');
});

test('las allocations permiten abonar a las facturas que el cajero elige', function () {
    $ctx = bootAbonosContext();
    $s1 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 3]);
    $s2 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 2]);
    $s3 = abonoCreditSale($this, $ctx, 100, ['daysAgo' => 1]);

    abonoPost($this, $ctx, [
        'amount' => 200,
        'allocations' => [
            ['sale_id' => $s3->id, 'amount' => 100],
            ['sale_id' => $s1->id, 'amount' => 100],
        ],
    ])->assertStatus(201);

    expect($s1->fresh()->credit_status)->toBe('pagada')
        ->and($s3->fresh()->credit_status)->toBe('pagada')
        ->and($s2->fresh()->credit_status)->toBe('pendiente');
});

test('una allocation no puede superar el saldo de su factura', function () {
    $ctx = bootAbonosContext();
    $sale = abonoCreditSale($this, $ctx, 100);

    abonoPost($this, $ctx, [
        'amount' => 150,
        'allocations' => [['sale_id' => $sale->id, 'amount' => 150]],
    ])->assertStatus(422)->assertJsonValidationErrors(['allocations.0.amount']);

    $this->assertDatabaseCount('credit_payments', 0);
});

test('la suma de las allocations debe coincidir con el abono', function () {
    $ctx = bootAbonosContext();
    $sale = abonoCreditSale($this, $ctx, 100);

    abonoPost($this, $ctx, [
        'amount' => 100,
        'allocations' => [['sale_id' => $sale->id, 'amount' => 60]],
    ])->assertStatus(422)->assertJsonValidationErrors(['allocations']);

    $this->assertDatabaseCount('credit_payments', 0);
});

test('no se puede abonar mas de lo que el cliente debe', function () {
    $ctx = bootAbonosContext();
    abonoCreditSale($this, $ctx, 100);
    abonoCreditSale($this, $ctx, 100);

    abonoPost($this, $ctx, ['amount' => 250])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['amount']);

    $this->assertDatabaseCount('credit_payments', 0);
    $this->assertDatabaseCount('credit_payment_applications', 0);
});

test('un centavo de diferencia por redondeo se acepta y se registra como pago exacto', function () {
    $ctx = bootAbonosContext();
    $sale = abonoCreditSale($this, $ctx, 240.00);

    // 9600.40 Bs / 40 = 240.01 $ -> un centavo sobre la deuda
    $data = abonoPost($this, $ctx, [
        'currency_id' => $ctx['bs']->id,
        'payment_method_id' => $ctx['pmBs']->id,
        'amount' => 9600.40,
    ])->assertStatus(201)->json('data');

    expect($data['amount'])->toEqual(9600.40)          // lo que realmente entró
        ->and($data['amount_in_base'])->toEqual(240.00) // lo que se aplicó
        ->and($data['allocations'][0]['status_after'])->toBe('pagada')
        ->and($sale->fresh()->balance)->toEqual(0);
});

test('mas de un centavo por encima de la deuda se rechaza', function () {
    $ctx = bootAbonosContext();
    abonoCreditSale($this, $ctx, 240.00);

    // 9601.20 Bs / 40 = 240.03 $
    abonoPost($this, $ctx, [
        'currency_id' => $ctx['bs']->id,
        'payment_method_id' => $ctx['pmBs']->id,
        'amount' => 9601.20,
    ])->assertStatus(422)->assertJsonValidationErrors(['amount']);

    $this->assertDatabaseCount('credit_payments', 0);
});

test('un metodo que requiere referencia la exige en los abonos', function () {
    $ctx = bootAbonosContext();
    $ctx['pmUsd']->update(['requires_reference' => true]);
    abonoCreditSale($this, $ctx, 100);

    abonoPost($this, $ctx, ['amount' => 50])
        ->assertStatus(422)->assertJsonValidationErrors(['reference']);

    abonoPost($this, $ctx, ['amount' => 50, 'reference' => 'abcd'])
        ->assertStatus(422)->assertJsonValidationErrors(['reference']);

    abonoPost($this, $ctx, ['amount' => 50, 'reference' => '1234'])
        ->assertStatus(201);

    $this->assertDatabaseHas('credit_payments', ['reference' => '1234']);
    $this->assertDatabaseCount('credit_payments', 1);
});

test('no se puede abonar a facturas de otro cliente', function () {
    $ctx = bootAbonosContext();
    $other = Customer::factory()->create(['company_id' => $ctx['company']->id]);
    $theirSale = abonoCreditSale($this, $ctx, 100, ['customer' => $other]);

    abonoPost($this, $ctx, [
        'amount' => 50,
        'allocations' => [['sale_id' => $theirSale->id, 'amount' => 50]],
    ])->assertStatus(422)->assertJsonValidationErrors(['allocations']);

    $this->assertDatabaseCount('credit_payments', 0);
});

test('no se puede abonar a un cliente de otra empresa', function () {
    $mine = bootAbonosContext();
    $theirs = bootAbonosContext();
    abonoCreditSale($this, $theirs, 100);

    abonoPost($this, $mine, [
        'customer_id' => $theirs['customer']->id,
        'amount' => 50,
    ])->assertStatus(422)->assertJsonValidationErrors(['customer_id']);

    $this->assertDatabaseCount('credit_payments', 0);
});

test('la moneda del abono debe coincidir con la del metodo de pago', function () {
    $ctx = bootAbonosContext();
    abonoCreditSale($this, $ctx, 100);

    abonoPost($this, $ctx, [
        'amount' => 50,
        'currency_id' => $ctx['usd']->id,
        'payment_method_id' => $ctx['pmBs']->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['currency_id']);
});

test('una moneda sin tasa valida se rechaza', function () {
    $ctx = bootAbonosContext();
    abonoCreditSale($this, $ctx, 100);
    $ctx['bs']->update(['exchange_rate' => 0]);

    abonoPost($this, $ctx, [
        'currency_id' => $ctx['bs']->id,
        'payment_method_id' => $ctx['pmBs']->id,
        'amount' => 1000,
    ])->assertStatus(422)->assertJsonValidationErrors(['currency_id']);
});

test('un cliente sin deuda no puede abonar', function () {
    $ctx = bootAbonosContext();

    abonoPost($this, $ctx, ['amount' => 50])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id']);
});

test('el historial lista los abonos del cliente con sus aplicaciones', function () {
    $ctx = bootAbonosContext();
    $other = Customer::factory()->create(['company_id' => $ctx['company']->id]);

    $mine = abonoCreditSale($this, $ctx, 100);
    abonoCreditSale($this, $ctx, 100, ['customer' => $other]);

    abonoPost($this, $ctx, ['amount' => 30])->assertStatus(201);
    abonoPost($this, $ctx, ['amount' => 20, 'customer_id' => $other->id])->assertStatus(201);

    $response = $this->actingAs($ctx['user'])
        ->getJson('/api/credit-payments?customer_id=' . $ctx['customer']->id)
        ->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.customer_id'))->toBe($ctx['customer']->id)
        ->and($response->json('data.0.allocations.0.sale_id'))->toBe($mine->id)
        ->and($response->json('data.0.allocations.0.amount_applied'))->toEqual(30);
});

test('los filtros parcial y pagada de /sales reflejan los abonos', function () {
    $ctx = bootAbonosContext();
    $partial = abonoCreditSale($this, $ctx, 100);
    $paid = abonoCreditSale($this, $ctx, 100);
    abonoCreditSale($this, $ctx, 100); // sin abonos: pendiente

    abonoPost($this, $ctx, [
        'amount' => 40,
        'allocations' => [['sale_id' => $partial->id, 'amount' => 40]],
    ])->assertStatus(201);

    abonoPost($this, $ctx, [
        'amount' => 100,
        'allocations' => [['sale_id' => $paid->id, 'amount' => 100]],
    ])->assertStatus(201);

    $parcial = $this->actingAs($ctx['user'])->getJson('/api/sales?payment_type=credito&status=parcial')->assertOk();
    $pagada = $this->actingAs($ctx['user'])->getJson('/api/sales?payment_type=credito&status=pagada')->assertOk();

    expect(abonoSaleIds($parcial))->toBe([$partial->id])
        ->and(abonoSaleIds($pagada))->toBe([$paid->id]);
});