<?php

use App\Models\Company;
use App\Models\CreditPayment;
use App\Models\CreditPaymentApplication;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Crea una venta a crédito directa (sin pasar por el controller, eso es T2).
 */
function makeCreditSale(array $saleAttrs = []): Sale
{
    $company = Company::factory()->create();
    $currency = Currency::factory()->create([
        'company_id' => $company->id,
        'is_base' => true,
        'exchange_rate' => 1,
    ]);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $user = User::factory()->create(['company_id' => $company->id]);
    $invoice = Invoice::create(['company_id' => $company->id, 'invoice_number' => 1]);

    return Sale::create(array_merge([
        'user_id' => $user->id,
        'client_id' => $customer->id,
        'company_id' => $company->id,
        'invoice_id' => $invoice->id,
        'total' => 100.00,
        'payment_type' => 'credito',
        'due_date' => now('America/Caracas')->addDays(15)->toDateString(),
        'currency_id' => $currency->id,
    ], $saleAttrs));
}

function applyCreditPayment(Sale $sale, float $amount, array $paymentAttrs = []): CreditPayment
{
    $paymentMethod = PaymentMethod::factory()->create([
        'company_id' => $sale->company_id,
        'currency_id' => $sale->currency_id,
    ]);

    $payment = CreditPayment::create(array_merge([
        'company_id' => $sale->company_id,
        'customer_id' => $sale->client_id,
        'user_id' => $sale->user_id,
        'currency_id' => $sale->currency_id,
        'payment_method_id' => $paymentMethod->id,
        'amount' => $amount,
        'exchange_rate' => 1,
        'amount_in_base' => $amount,
    ], $paymentAttrs));

    CreditPaymentApplication::create([
        'credit_payment_id' => $payment->id,
        'sale_id' => $sale->id,
        'amount' => $amount,
    ]);

    return $payment;
}

test('una venta a credito sin abonos esta pendiente con balance igual al total', function () {
    $sale = makeCreditSale();

    expect($sale->paid_amount)->toBe(0.0)
        ->and($sale->balance)->toBe(100.0)
        ->and($sale->credit_status)->toBe('pendiente');
});

test('un abono parcial deja la factura parcial con su balance', function () {
    $sale = makeCreditSale();
    applyCreditPayment($sale, 30.00);

    $sale->refresh();

    expect($sale->paid_amount)->toBe(30.0)
        ->and($sale->balance)->toBe(70.0)
        ->and($sale->credit_status)->toBe('parcial');
});

test('abonos que cubren el total dejan la factura pagada', function () {
    $sale = makeCreditSale();
    applyCreditPayment($sale, 60.00);
    applyCreditPayment($sale, 40.00);

    $sale->refresh();

    expect($sale->paid_amount)->toBe(100.0)
        ->and($sale->balance)->toBe(0.0)
        ->and($sale->credit_status)->toBe('pagada');
});

test('una factura con saldo y due_date pasada esta vencida', function () {
    $sale = makeCreditSale(['due_date' => now('America/Caracas')->subDay()->toDateString()]);
    applyCreditPayment($sale, 30.00);

    $sale->refresh();

    expect($sale->credit_status)->toBe('vencida');
});

test('una factura con saldo cuyo vencimiento es hoy no esta vencida', function () {
    $sale = makeCreditSale(['due_date' => now('America/Caracas')->toDateString()]);

    expect($sale->credit_status)->toBe('pendiente');
});

test('una venta de contado no tiene estado de credito', function () {
    $sale = makeCreditSale(['payment_type' => 'contado', 'due_date' => null]);

    expect($sale->credit_status)->toBeNull();
});

test('payment methods tienen requires_reference en falso por defecto', function () {
    $method = PaymentMethod::factory()->create();

    expect($method->fresh()->requires_reference)->toBeFalse();
});

test('los pagos guardan la referencia de 4 digitos del pago movil', function () {
    $sale = makeCreditSale();

    SalePayment::create([
        'sale_id' => $sale->id,
        'payment_method_id' => PaymentMethod::factory()->create([
            'company_id' => $sale->company_id,
            'currency_id' => $sale->currency_id,
        ])->id,
        'amount' => 50.00,
        'currency_id' => $sale->currency_id,
        'amount_in_base' => 50.00,
        'reference' => '1234',
    ]);

    $this->assertDatabaseHas('sale_payments', [
        'sale_id' => $sale->id,
        'reference' => '1234',
    ]);

    $payment = applyCreditPayment($sale, 10.00, ['reference' => '9876']);

    $this->assertDatabaseHas('credit_payments', [
        'id' => $payment->id,
        'reference' => '9876',
    ]);
});

test('un cliente tiene sus abonos y una factura sus aplicaciones', function () {
    $sale = makeCreditSale();
    $payment = applyCreditPayment($sale, 25.00);

    $customer = Customer::find($sale->client_id);

    expect($customer->creditPayments)->toHaveCount(1)
        ->and($customer->creditPayments->first()->id)->toBe($payment->id)
        ->and($sale->creditPaymentApplications)->toHaveCount(1)
        ->and($sale->creditPaymentApplications->first()->amount)->toBe(25.0)
        ->and($payment->applications)->toHaveCount(1);
});
