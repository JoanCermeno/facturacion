<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Contexto: empresa con moneda base y un admin. */
function bootRefPmContext(): array
{
    $company = Company::factory()->create();

    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);

    $currency = Currency::factory()->create([
        'company_id' => $company->id,
        'is_base' => true,
        'exchange_rate' => 1,
        'conversion_type' => 'multiply',
    ]);

    return compact('company', 'user', 'currency');
}

function refPmCreate(array $ctx, bool $requiresReference): PaymentMethod
{
    return PaymentMethod::factory()->create([
        'company_id' => $ctx['company']->id,
        'currency_id' => $ctx['currency']->id,
        'status' => 'activo',
        'requires_reference' => $requiresReference,
    ]);
}

function refPmPayload(array $ctx, array $overrides = []): array
{
    return array_merge([
        'code' => 'PMOVIL',
        'description' => 'Pago Móvil',
        'currency_id' => $ctx['currency']->id,
        'status' => 'activo',
    ], $overrides);
}

test('el listado incluye requires_reference de cada metodo', function () {
    $ctx = bootRefPmContext();
    refPmCreate($ctx, true);
    refPmCreate($ctx, false);

    $rows = collect($this->actingAs($ctx['user'])->getJson('/api/payment-methods')->assertOk()->json());

    expect($rows)->toHaveCount(2)
        ->and($rows->where('requires_reference', true)->count())->toBe(1)
        ->and($rows->where('requires_reference', false)->count())->toBe(1);
});

test('el detalle incluye requires_reference', function () {
    $ctx = bootRefPmContext();
    $method = refPmCreate($ctx, true);

    $this->actingAs($ctx['user'])
        ->getJson("/api/payment-methods/{$method->id}")
        ->assertOk()
        ->assertJsonPath('requires_reference', true);
});

test('un admin puede crear un metodo que requiere referencia', function () {
    $ctx = bootRefPmContext();

    $this->actingAs($ctx['user'])
        ->postJson('/api/payment-methods', refPmPayload($ctx, ['requires_reference' => true]))
        ->assertCreated()
        ->assertJsonPath('requires_reference', true);

    $this->assertDatabaseHas('payment_methods', ['code' => 'PMOVIL', 'requires_reference' => true]);
});

test('al crear sin el campo queda en falso y la respuesta lo incluye', function () {
    $ctx = bootRefPmContext();

    $this->actingAs($ctx['user'])
        ->postJson('/api/payment-methods', refPmPayload($ctx))
        ->assertCreated()
        ->assertJsonPath('requires_reference', false);

    $this->assertDatabaseHas('payment_methods', ['code' => 'PMOVIL', 'requires_reference' => false]);
});

test('un admin puede activar requires_reference en un metodo existente', function () {
    $ctx = bootRefPmContext();
    $method = refPmCreate($ctx, false);

    $this->actingAs($ctx['user'])
        ->putJson("/api/payment-methods/{$method->id}", ['requires_reference' => true])
        ->assertOk()
        ->assertJsonPath('requires_reference', true);

    expect($method->fresh()->requires_reference)->toBeTrue();
});

test('actualizar otro campo no cambia requires_reference', function () {
    $ctx = bootRefPmContext();
    $method = refPmCreate($ctx, true);

    $this->actingAs($ctx['user'])
        ->putJson("/api/payment-methods/{$method->id}", ['description' => 'Pago Móvil BDV'])
        ->assertOk()
        ->assertJsonPath('requires_reference', true);

    expect($method->fresh()->requires_reference)->toBeTrue();
});

test('un valor no booleano se rechaza', function () {
    $ctx = bootRefPmContext();

    $this->actingAs($ctx['user'])
        ->postJson('/api/payment-methods', refPmPayload($ctx, ['requires_reference' => 'quizas']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['requires_reference']);

    $this->assertDatabaseCount('payment_methods', 0);
});