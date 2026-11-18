<?php

use App\Models\CashRegister;
use App\Models\Company;
use App\Models\CreditPayment;
use App\Models\CreditPaymentApplication;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Department;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Contexto: empresa con moneda base ($), cajero con caja abierta, producto y cliente. */
function bootCuentaContext(): array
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

    $pm = PaymentMethod::factory()->create([
        'company_id' => $company->id,
        'currency_id' => $usd->id,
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

    return compact('company', 'user', 'usd', 'pm', 'product', 'register', 'customer');
}

/** Fecha (Y-m-d) en hora de Caracas, desplazada $offset días. */
function cuentaDay(int $offset = 0): string
{
    return now('America/Caracas')->addDays($offset)->toDateString();
}

/**
 * Crea una venta por la API y fija su total y antigüedad.
 * $opts: customer, type ('credito'|'contado'), daysAgo, due (Y-m-d).
 */
function cuentaSale($test, array $ctx, float $total, array $opts = []): Sale
{
    $customer = $opts['customer'] ?? $ctx['customer'];
    $type = $opts['type'] ?? 'credito';

    $payload = [
        'cash_register_id' => $ctx['register']->id,
        'customer_id' => $customer->id,
        'items' => [['product_id' => $ctx['product']->id, 'quantity' => 1]],
    ];

    if ($type === 'credito') {
        $payload['payment_type'] = 'credito';
        $payload['due_date'] = $opts['due'] ?? cuentaDay(30);
    } else {
        $payload['payments'] = [['payment_method_id' => $ctx['pm']->id, 'amount' => 10.00]];
    }

    $test->actingAs($ctx['user'])->postJson('/api/sales', $payload)->assertStatus(201);

    $id = Sale::query()->latest('id')->firstOrFail()->id;

    Sale::whereKey($id)->update([
        'total' => $total,
        'created_at' => now()->subDays($opts['daysAgo'] ?? 0),
    ]);

    return Sale::findOrFail($id);
}

/** Registra un abono directamente en la base de datos (en $, tasa 1). */
function cuentaAbono(array $ctx, Sale $sale, float $amount): CreditPayment
{
    $payment = CreditPayment::create([
        'company_id' => $ctx['company']->id,
        'customer_id' => $sale->client_id,
        'user_id' => $ctx['user']->id,
        'currency_id' => $ctx['usd']->id,
        'payment_method_id' => $ctx['pm']->id,
        'amount' => $amount,
        'exchange_rate' => 1,
        'amount_in_base' => $amount,
    ]);

    CreditPaymentApplication::create([
        'credit_payment_id' => $payment->id,
        'sale_id' => $sale->id,
        'amount' => $amount,
    ]);

    return $payment;
}

function cuentaGet($test, array $ctx, int $customerId)
{
    return $test->actingAs($ctx['user'])->getJson("/api/customers/{$customerId}/account");
}

test('devuelve el cliente, sus facturas a credito y los saldos', function () {
    $ctx = bootCuentaContext();
    $s1 = cuentaSale($this, $ctx, 100, ['daysAgo' => 5, 'due' => cuentaDay(10)]);
    $s2 = cuentaSale($this, $ctx, 150, ['daysAgo' => 2, 'due' => cuentaDay(20)]);
    cuentaAbono($ctx, $s1, 40);

    $data = cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data');

    expect($data['customer']['id'])->toBe($ctx['customer']->id)
        ->and($data['customer']['name'])->toBe($ctx['customer']->name)
        ->and($data['invoices'])->toHaveCount(2);

    $first = $data['invoices'][0];

    expect($first['sale_id'])->toBe($s1->id)
        ->and($first['invoice_number'])->toStartWith('FAC-')
        ->and($first['total'])->toEqual(100)
        ->and($first['paid_amount'])->toEqual(40)
        ->and($first['balance'])->toEqual(60)
        ->and($first['status'])->toBe('parcial')
        ->and($first['due_date'])->toBe(cuentaDay(10))
        ->and($first['currency_id'])->toBe($ctx['usd']->id)
        ->and($first['code'])->toBe('$')
        ->and($data['invoices'][1]['sale_id'])->toBe($s2->id)
        ->and($data['invoices'][1]['status'])->toBe('pendiente');

    expect($data['balances_by_currency'])->toHaveCount(1)
        ->and($data['balances_by_currency'][0]['currency_id'])->toBe($ctx['usd']->id)
        ->and($data['balances_by_currency'][0]['code'])->toBe('$')
        ->and($data['balances_by_currency'][0]['balance'])->toEqual(210)
        ->and($data['balance_total_base'])->toEqual(210);
});

test('las facturas salen de la mas antigua a la mas reciente', function () {
    $ctx = bootCuentaContext();
    $recent = cuentaSale($this, $ctx, 100, ['daysAgo' => 1]);
    $old = cuentaSale($this, $ctx, 100, ['daysAgo' => 9]);

    $ids = collect(cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data.invoices'))
        ->pluck('sale_id')->all();

    expect($ids)->toBe([$old->id, $recent->id]);
});

test('una factura pagada aparece con saldo cero y no suma a la deuda', function () {
    $ctx = bootCuentaContext();
    $paid = cuentaSale($this, $ctx, 100, ['daysAgo' => 4]);
    cuentaSale($this, $ctx, 50, ['daysAgo' => 1]);
    cuentaAbono($ctx, $paid, 100);

    $data = cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data');

    expect($data['invoices'])->toHaveCount(2)
        ->and($data['invoices'][0]['status'])->toBe('pagada')
        ->and($data['invoices'][0]['balance'])->toEqual(0)
        ->and($data['balances_by_currency'][0]['balance'])->toEqual(50)
        ->and($data['balance_total_base'])->toEqual(50);
});

test('una factura con fecha de vencimiento pasada figura como vencida', function () {
    $ctx = bootCuentaContext();
    cuentaSale($this, $ctx, 100, ['due' => cuentaDay(-3)]);

    $invoice = cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data.invoices.0');

    expect($invoice['status'])->toBe('vencida')
        ->and($invoice['balance'])->toEqual(100);
});

test('no incluye ventas de contado ni facturas de otros clientes', function () {
    $ctx = bootCuentaContext();
    $other = Customer::factory()->create(['company_id' => $ctx['company']->id]);

    $credit = cuentaSale($this, $ctx, 100);
    cuentaSale($this, $ctx, 100, ['type' => 'contado']);
    cuentaSale($this, $ctx, 100, ['customer' => $other]);

    $invoices = cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data.invoices');

    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]['sale_id'])->toBe($credit->id);
});

test('un cliente sin facturas a credito devuelve la cuenta vacia', function () {
    $ctx = bootCuentaContext();

    $data = cuentaGet($this, $ctx, $ctx['customer']->id)->assertOk()->json('data');

    expect($data['invoices'])->toBe([])
        ->and($data['balances_by_currency'])->toBe([])
        ->and($data['balance_total_base'])->toEqual(0);
});

test('un cliente de otra empresa responde 404', function () {
    $mine = bootCuentaContext();
    $theirs = bootCuentaContext();

    cuentaGet($this, $mine, $theirs['customer']->id)->assertNotFound();
});

test('un invitado no puede ver la cuenta de un cliente', function () {
    $ctx = bootCuentaContext();

    $this->getJson("/api/customers/{$ctx['customer']->id}/account")->assertUnauthorized();
});