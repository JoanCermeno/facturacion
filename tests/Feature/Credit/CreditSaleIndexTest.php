<?php

use App\Models\CashRegister;
use App\Models\Company;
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
 * Contexto de cobranzas: empresa, cajero con caja abierta, método de pago,
 * producto con stock y un cliente.
 * Devuelve [$company, $user, $paymentMethod, $product, $register, $customer].
 */
function bootCobranzasContext(): array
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
        'stock' => 500,
        'cost' => 10.00,
    ]);

    $register = CashRegister::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'status' => 'open',
    ]);

    $customer = Customer::factory()->create(['company_id' => $company->id]);

    return [$company, $user, $paymentMethod, $product, $register, $customer];
}

/** Fecha (Y-m-d) en hora de Caracas, desplazada $offset días. */
function caracasDay(int $offset = 0): string
{
    return now('America/Caracas')->addDays($offset)->toDateString();
}

/** Crea una venta vía API y la devuelve. */
function postSale($test, array $ctx, array $overrides = []): Sale
{
    [, $user, , $product, $register] = $ctx;

    $payload = array_merge([
        'cash_register_id' => $register->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ], $overrides);

    $test->actingAs($user)->postJson('/api/sales', $payload)->assertStatus(201);

    return Sale::query()->latest('id')->firstOrFail();
}

function creditSale($test, array $ctx, ?string $dueDate = null): Sale
{
    [, , , , , $customer] = $ctx;

    return postSale($test, $ctx, [
        'payment_type' => 'credito',
        'customer_id' => $customer->id,
        'due_date' => $dueDate ?? caracasDay(30),
    ]);
}

function cashSale($test, array $ctx): Sale
{
    [, , $pm] = $ctx;

    return postSale($test, $ctx, [
        'payments' => [['payment_method_id' => $pm->id, 'amount' => 10.00]],
    ]);
}

/** Llama a GET /api/sales como el cajero del contexto. */
function listSales($test, array $ctx, string $query = '')
{
    return $test->actingAs($ctx[1])->getJson('/api/sales' . $query);
}

function listedIds($response): array
{
    return collect($response->json('data'))->pluck('id')->sort()->values()->all();
}

test('payment_type=credito solo lista ventas a credito', function () {
    $ctx = bootCobranzasContext();
    $credit = creditSale($this, $ctx);
    cashSale($this, $ctx);

    $response = listSales($this, $ctx, '?payment_type=credito')->assertOk();

    expect(listedIds($response))->toBe([$credit->id])
        ->and($response->json('data.0.payment_type'))->toBe('credito');
});

test('una venta a credito sin abonos expone paid_amount 0 y balance igual al total', function () {
    $ctx = bootCobranzasContext();
    $sale = creditSale($this, $ctx, caracasDay(15));

    $row = listSales($this, $ctx, '?payment_type=credito')->assertOk()->json('data.0');

    expect($row['id'])->toBe($sale->id)
        ->and($row['customer_id'])->toBe($ctx[5]->id)
        ->and($row['paid_amount'])->toEqual(0)
        ->and($row['balance'])->toEqual($row['total'])
        ->and($row['status'])->toBe('pendiente')
        ->and($row['due_date'])->toBe(caracasDay(15));
});

test('una venta de contado figura como pagada: balance 0 y status completed', function () {
    $ctx = bootCobranzasContext();
    cashSale($this, $ctx);

    $row = listSales($this, $ctx)->assertOk()->json('data.0');

    expect($row['payment_type'])->toBe('contado')
        ->and($row['balance'])->toEqual(0)
        ->and($row['paid_amount'])->toEqual($row['total'])
        ->and($row['status'])->toBe('completed');
});

test('status=vencida y status=pendiente filtran por el estado calculado', function () {
    $ctx = bootCobranzasContext();
    $overdue = creditSale($this, $ctx);
    $pending = creditSale($this, $ctx);

    Sale::whereKey($overdue->id)->update(['due_date' => caracasDay(-1)]);
    Sale::whereKey($pending->id)->update(['due_date' => caracasDay(10)]);

    expect(listedIds(listSales($this, $ctx, '?status=vencida')->assertOk()))->toBe([$overdue->id])
        ->and(listedIds(listSales($this, $ctx, '?status=pendiente')->assertOk()))->toBe([$pending->id]);
});

test('una factura que vence hoy no sale como vencida', function () {
    $ctx = bootCobranzasContext();
    $today = creditSale($this, $ctx, caracasDay(0));

    expect(listedIds(listSales($this, $ctx, '?status=vencida')->assertOk()))->toBe([])
        ->and(listedIds(listSales($this, $ctx, '?status=pendiente')->assertOk()))->toBe([$today->id]);
});

test('status=pagada no lista facturas sin abonos', function () {
    $ctx = bootCobranzasContext();
    creditSale($this, $ctx);

    expect(listedIds(listSales($this, $ctx, '?status=pagada')->assertOk()))->toBe([]);
});

test('un status invalido responde 422', function () {
    $ctx = bootCobranzasContext();

    listSales($this, $ctx, '?status=inventado')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

test('due_before incluye las facturas que vencen hasta esa fecha', function () {
    $ctx = bootCobranzasContext();
    $soon = creditSale($this, $ctx, caracasDay(5));
    creditSale($this, $ctx, caracasDay(20));

    $response = listSales($this, $ctx, '?due_before=' . caracasDay(10))->assertOk();

    expect(listedIds($response))->toBe([$soon->id]);
});

test('upcoming=7 lista solo lo que vence en los proximos 7 dias', function () {
    $ctx = bootCobranzasContext();
    $inRange = creditSale($this, $ctx, caracasDay(3));
    creditSale($this, $ctx, caracasDay(20));
    creditSale($this, $ctx, caracasDay(-2));

    $response = listSales($this, $ctx, '?upcoming=7')->assertOk();

    expect(listedIds($response))->toBe([$inRange->id]);
});

test('from y to filtran por fecha de creacion', function () {
    $ctx = bootCobranzasContext();
    $old = creditSale($this, $ctx);
    $recent = creditSale($this, $ctx);

    Sale::whereKey($old->id)->update(['created_at' => now()->subDays(40)]);

    $fromRecent = '?from=' . now()->subDays(10)->toDateString();
    $toOld = '?to=' . now()->subDays(30)->toDateString();

    expect(listedIds(listSales($this, $ctx, $fromRecent)->assertOk()))->toBe([$recent->id])
        ->and(listedIds(listSales($this, $ctx, $toOld)->assertOk()))->toBe([$old->id]);
});

test('to anterior a from responde 422', function () {
    $ctx = bootCobranzasContext();

    listSales($this, $ctx, '?from=2026-11-10&to=2026-11-01')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['to']);
});

test('no lista ventas a credito de otra empresa', function () {
    $mine = bootCobranzasContext();
    $theirs = bootCobranzasContext();

    $mySale = creditSale($this, $mine);
    creditSale($this, $theirs);

    $response = listSales($this, $mine, '?payment_type=credito')->assertOk();

    expect(listedIds($response))->toBe([$mySale->id]);
});