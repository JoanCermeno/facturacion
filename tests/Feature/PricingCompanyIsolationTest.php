<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\Department;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Empresa completa: admin, producto con una unidad y un precio (100 $, 30 % de ganancia).
 */
function bootPrecioContext(): array
{
    $company = Company::factory()->create();

    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);

    $currency = Currency::factory()->create([
        'company_id' => $company->id,
        'is_base' => true,
        'exchange_rate' => 1,
        'conversion_type' => 'multiply',
    ]);

    $department = Department::factory()->create(['company_id' => $company->id]);

    $product = Product::factory()->create([
        'company_id' => $company->id,
        'department_id' => $department->id,
        'currency_id' => $currency->id,
        'cost' => 10,
        'base_unit' => 'Unit',
    ]);

    $priceType = PriceType::create([
    'company_id' => $company->id,
    'name' => 'Contado',
    'slug' => 'contado-' . $company->id, // el slug es único en toda la tabla
]);

    $unit = ProductUnit::create([
        'product_id' => $product->id,
        'unit_type' => 'Unit',
        'conversion_factor' => 1,
    ]);

    $price = ProductPrice::create([
        'product_unit_id' => $unit->id,
        'price_type_id' => $priceType->id,
        'price_usd' => 100,
        'profit_percentage' => 30,
    ]);

    return compact('company', 'user', 'product', 'unit', 'price');
}

/** PUT /api/pricing/update como el admin del contexto. */
function precioUpdate($test, array $ctx, array $payload)
{
    return $test->actingAs($ctx['user'], 'sanctum')->putJson('/api/pricing/update', $payload);
}

test('el listado de precios solo muestra productos de mi empresa', function () {
    $mine = bootPrecioContext();
    $theirs = bootPrecioContext();

    $ids = collect(
        $this->actingAs($mine['user'], 'sanctum')->getJson('/api/pricing')->assertOk()->json('data')
    )->pluck('id')->all();

    expect($ids)->toBe([$mine['product']->id]);
});

test('un admin puede actualizar el precio de su producto y queda en el historial', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => 150, 'profit_percentage' => 50]],
        'change_reason' => 'Ajuste de temporada',
    ])->assertOk();

    $this->assertDatabaseHas('product_prices', [
        'id' => $ctx['price']->id,
        'price_usd' => 150,
        'profit_percentage' => 50,
    ]);

    $this->assertDatabaseHas('price_histories', [
        'product_price_id' => $ctx['price']->id,
        'user_id' => $ctx['user']->id,
        'old_price' => 100,
        'new_price' => 150,
        'change_reason' => 'Ajuste de temporada',
    ]);
});

test('sin motivo el historial guarda Actualizacion manual', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => 120]],
    ])->assertOk();

    $this->assertDatabaseHas('price_histories', [
        'product_price_id' => $ctx['price']->id,
        'change_reason' => 'Actualización manual',
    ]);
});

test('si el precio no cambia no se registra historial', function () {
    $ctx = bootPrecioContext();

    $response = precioUpdate($this, $ctx, [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => 100, 'profit_percentage' => 30]],
    ])->assertOk();

    expect($response->json('updated_prices'))->toBe([]);
    $this->assertDatabaseCount('price_histories', 0);
});

test('no se puede actualizar el precio de otra empresa', function () {
    $mine = bootPrecioContext();
    $theirs = bootPrecioContext();

    precioUpdate($this, $mine, [
        'prices' => [['id' => $theirs['price']->id, 'price_usd' => 1]],
    ])->assertStatus(422)->assertJsonValidationErrors(['prices']);

    expect($theirs['price']->fresh()->price_usd)->toEqual(100);
    $this->assertDatabaseCount('price_histories', 0);
});

test('un lote con un precio ajeno se rechaza completo', function () {
    $mine = bootPrecioContext();
    $theirs = bootPrecioContext();

    precioUpdate($this, $mine, [
        'prices' => [
            ['id' => $mine['price']->id, 'price_usd' => 200],
            ['id' => $theirs['price']->id, 'price_usd' => 1],
        ],
    ])->assertStatus(422);

    // Ni el propio ni el ajeno cambiaron
    expect($mine['price']->fresh()->price_usd)->toEqual(100)
        ->and($theirs['price']->fresh()->price_usd)->toEqual(100);
    $this->assertDatabaseCount('price_histories', 0);
});

test('un id de precio inexistente responde 422', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [['id' => 999999, 'price_usd' => 10]],
    ])->assertStatus(422);
});

test('el mismo precio repetido en el lote se rechaza', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [
            ['id' => $ctx['price']->id, 'price_usd' => 110],
            ['id' => $ctx['price']->id, 'price_usd' => 120],
        ],
    ])->assertStatus(422);

    expect($ctx['price']->fresh()->price_usd)->toEqual(100);
});

test('un motivo demasiado largo se rechaza con 422', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => 110]],
        'change_reason' => str_repeat('a', 300),
    ])->assertStatus(422)->assertJsonValidationErrors(['change_reason']);

    expect($ctx['price']->fresh()->price_usd)->toEqual(100);
});

test('un precio negativo se rechaza', function () {
    $ctx = bootPrecioContext();

    precioUpdate($this, $ctx, [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => -5]],
    ])->assertStatus(422);

    expect($ctx['price']->fresh()->price_usd)->toEqual(100);
});

test('el historial de precios solo muestra cambios de mi empresa', function () {
    $mine = bootPrecioContext();
    $theirs = bootPrecioContext();

    precioUpdate($this, $mine, [
        'prices' => [['id' => $mine['price']->id, 'price_usd' => 150]],
    ])->assertOk();

    precioUpdate($this, $theirs, [
        'prices' => [['id' => $theirs['price']->id, 'price_usd' => 180]],
    ])->assertOk();

    $rows = $this->actingAs($mine['user'], 'sanctum')
        ->getJson('/api/pricing/history')
        ->assertOk()
        ->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['product_price_id'])->toBe($mine['price']->id);
});

test('un invitado no puede actualizar precios', function () {
    $ctx = bootPrecioContext();

    $this->putJson('/api/pricing/update', [
        'prices' => [['id' => $ctx['price']->id, 'price_usd' => 1]],
    ])->assertUnauthorized();
});