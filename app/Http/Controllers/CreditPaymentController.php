<?php

namespace App\Http\Controllers;

use App\Models\CreditPayment;
use App\Models\CreditPaymentApplication;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cobranzas: abonos a cuentas por cobrar (S2, S6, S8).
 * Todos los montos se calculan en centavos enteros para evitar errores de redondeo.
 */
class CreditPaymentController extends Controller
{
    /** Tolerancia de redondeo: 1 centavo de moneda base. */
    private const TOLERANCE_CENTS = 1;

    /**
     * GET /credit-payments?customer_id=  → historial de abonos.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->company_id, 403, 'Tu usuario no pertenece a una empresa.');

        $request->validate(['customer_id' => 'nullable|integer']);

        $payments = CreditPayment::with($this->relations())
            ->where('company_id', $user->company_id)
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $payments->getCollection()->transform(fn ($payment) => $this->present($payment, false));

        return response()->json($payments);
    }

    /**
     * POST /credit-payments
     * { customer_id, amount, currency_id, payment_method_id, reference?, allocations?: [{sale_id, amount}] }
     *
     * - amount: en la moneda del abono (normalmente Bs).
     * - allocations.*.amount: en la moneda de la factura (moneda base).
     * - Sin allocations: se reparte por antigüedad (FIFO).
     */
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->company_id, 403, 'Tu usuario no pertenece a una empresa.');
        $companyId = $user->company_id;

        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'amount' => 'required|numeric|min:0.01',
            'currency_id' => ['required', Rule::exists('currencies', 'id')->where('company_id', $companyId)],
            'payment_method_id' => ['required', Rule::exists('payment_methods', 'id')->where('company_id', $companyId)],
            'reference' => ['nullable', 'regex:/^\d{4}$/'],
            'allocations' => 'nullable|array',
            'allocations.*.sale_id' => 'required|integer|distinct',
            'allocations.*.amount' => 'required|numeric|min:0.01',
        ]);

        $method = PaymentMethod::where('company_id', $companyId)->findOrFail($data['payment_method_id']);
        $currency = Currency::where('company_id', $companyId)->findOrFail($data['currency_id']);
        $base = Currency::where('company_id', $companyId)->where('is_base', true)->first();

        if (! $base) {
            $this->fail('currency_id', 'La empresa no tiene moneda base definida.');
        }
        if ((int) $method->currency_id !== (int) $currency->id) {
            $this->fail('currency_id', 'La moneda del abono no coincide con la del método de pago.');
        }
        if ($method->requires_reference && empty($data['reference'])) {
            $this->fail('reference', 'Este método de pago requiere los últimos 4 dígitos de la referencia.');
        }

        // Tasa del día (la lee el backend, no el frontend)
        [$rate, $amountInBase] = $this->toBase($currency, (float) $data['amount']);
        $amountCents = $this->cents($amountInBase);

        if ($amountCents < 1) {
            $this->fail('amount', 'El monto es menor a un centavo en moneda base.');
        }

        $payment = DB::transaction(function () use ($data, $user, $companyId, $currency, $base, $rate, $amountCents) {
            $customer = Customer::where('company_id', $companyId)->findOrFail($data['customer_id']);

            $plan = ! empty($data['allocations'])
                ? $this->planDirected($companyId, $customer, $base, $data['allocations'], $amountCents)
                : $this->planFifo($companyId, $customer, $base, $amountCents);

            // Dentro de la tolerancia se registra como pago exacto: lo aplicado.
            $appliedCents = array_sum($plan);

            $payment = CreditPayment::create([
                'company_id' => $companyId,
                'customer_id' => $customer->id,
                'user_id' => $user->id,
                'currency_id' => $currency->id,
                'payment_method_id' => $data['payment_method_id'],
                'amount' => round((float) $data['amount'], 2),
                'exchange_rate' => $rate,
                'amount_in_base' => $this->money($appliedCents),
                'reference' => $data['reference'] ?? null,
            ]);

            foreach ($plan as $saleId => $cents) {
                CreditPaymentApplication::create([
                    'credit_payment_id' => $payment->id,
                    'sale_id' => $saleId,
                    'amount' => $this->money($cents),
                ]);
            }

            return $payment;
        });

        $payment->load($this->relations());

        return response()->json(['data' => $this->present($payment, true)], 201);
    }

    // ─── Planes de reparto ──────────────────────────────

    /** Abono dirigido: el cajero elige a qué facturas va cada monto. */
    private function planDirected(int $companyId, Customer $customer, Currency $base, array $allocations, int $amountCents): array
    {
        $ids = collect($allocations)->pluck('sale_id')->all();

        $sales = Sale::where('company_id', $companyId)
            ->where('client_id', $customer->id)
            ->where('payment_type', 'credito')
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($sales->count() !== count($ids)) {
            $this->fail('allocations', 'Una o más facturas no existen, no son a crédito o no pertenecen a este cliente.');
        }

        $paid = $this->paidByInvoice($sales->keys()->all());
        $plan = [];

        foreach ($allocations as $i => $allocation) {
            $sale = $sales[$allocation['sale_id']];
            $this->assertInvoiceInBase($sale, $base, "allocations.$i.sale_id");

            $balanceCents = $this->cents($sale->total) - ($paid[$sale->id] ?? 0);
            $allocCents = $this->cents($allocation['amount']);

            if ($allocCents > $balanceCents) {
                $this->fail("allocations.$i.amount", 'El monto supera el saldo pendiente de la factura (saldo: ' . $this->fmt($balanceCents) . ').');
            }

            $plan[$sale->id] = $allocCents;
        }

        $sumCents = array_sum($plan);
        if (abs($sumCents - $amountCents) > self::TOLERANCE_CENTS) {
            $this->fail('allocations', 'La suma de las asignaciones (' . $this->fmt($sumCents) . ') debe coincidir con el abono en moneda base (' . $this->fmt($amountCents) . ').');
        }

        return $plan;
    }

    /** Abono global: se reparte por fecha de creación, la más antigua primero. */
    private function planFifo(int $companyId, Customer $customer, Currency $base, int $amountCents): array
    {
        $sales = Sale::where('company_id', $companyId)
            ->where('client_id', $customer->id)
            ->where('payment_type', 'credito')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $paid = $this->paidByInvoice($sales->pluck('id')->all());

        $remaining = $amountCents;
        $totalBalance = 0;
        $plan = [];

        foreach ($sales as $sale) {
            $balance = $this->cents($sale->total) - ($paid[$sale->id] ?? 0);
            if ($balance <= 0) {
                continue;
            }

            $this->assertInvoiceInBase($sale, $base, 'customer_id');
            $totalBalance += $balance;

            $apply = min($balance, $remaining);
            if ($apply > 0) {
                $plan[$sale->id] = $apply;
                $remaining -= $apply;
            }
        }

        if ($totalBalance === 0) {
            $this->fail('customer_id', 'El cliente no tiene facturas con saldo pendiente.');
        }

        if ($remaining > self::TOLERANCE_CENTS) {
            $this->fail('amount', 'El abono (' . $this->fmt($amountCents) . ') supera la deuda pendiente del cliente (' . $this->fmt($totalBalance) . ').');
        }

        return $plan;
    }

    // ─── Utilidades ─────────────────────────────────────

    /** @return array{0: float, 1: float} [tasa, monto en moneda base] */
    private function toBase(Currency $currency, float $amount): array
    {
        if ($currency->is_base) {
            return [1.0, round($amount, 2)];
        }

        if ($currency->exchange_rate <= 0) {
            $this->fail('currency_id', 'La moneda no tiene una tasa de cambio válida.');
        }

        try {
            $converted = $currency->convertToBase($amount);
        } catch (\Throwable) {
            $this->fail('currency_id', 'La moneda no tiene un tipo de conversión válido.');
        }

        return [$currency->exchange_rate, round($converted, 2)];
    }

    /** Abonado por factura (en centavos) — se llama DESPUÉS de bloquear las facturas. */
    private function paidByInvoice(array $saleIds): array
    {
        if (empty($saleIds)) {
            return [];
        }

        return CreditPaymentApplication::whereIn('sale_id', $saleIds)
            ->selectRaw('sale_id, SUM(amount) as paid')
            ->groupBy('sale_id')
            ->pluck('paid', 'sale_id')
            ->map(fn ($value) => $this->cents($value))
            ->all();
    }

    private function assertInvoiceInBase(Sale $sale, Currency $base, string $field): void
    {
        if ((int) $sale->currency_id !== (int) $base->id) {
            $this->fail($field, 'La factura no está en moneda base y no se puede abonar.');
        }
    }

    private function relations(): array
    {
        return [
            'customer:id,name',
            'user:id,name',
            'paymentMethod:id,description',
            'currency:id,name,symbol',
            'applications' => fn ($q) => $q->orderBy('id'),
            'applications.sale.invoice',
            'applications.sale.creditPaymentApplications',
        ];
    }

    private function present(CreditPayment $payment, bool $withBalances): array
    {
        return [
            'id' => $payment->id,
            'customer_id' => $payment->customer_id,
            'customer_name' => $payment->customer?->name,
            'cashier_name' => $payment->user?->name,
            'payment_method_id' => $payment->payment_method_id,
            'payment_method' => $payment->paymentMethod?->description,
            'currency_id' => $payment->currency_id,
            'currency_symbol' => $payment->currency?->symbol,
            'amount' => $payment->amount,
            'exchange_rate' => $payment->exchange_rate,
            'amount_in_base' => $payment->amount_in_base,
            'reference' => $payment->reference,
            'created_at' => $payment->created_at,
            'allocations' => $payment->applications->map(function ($application) use ($withBalances) {
                $sale = $application->sale;

                $row = [
                    'sale_id' => $application->sale_id,
                    'invoice_number' => $sale?->invoice
                        ? 'FAC-' . str_pad($sale->invoice->invoice_number, 6, '0', STR_PAD_LEFT)
                        : null,
                    'amount_applied' => $application->amount,
                ];

                // Saldo y estado actuales: solo en la respuesta del abono recién creado
                if ($withBalances) {
                    $row['balance_after'] = $sale->balance;
                    $row['status_after'] = $sale->credit_status;
                }

                return $row;
            })->values(),
        ];
    }

    private function cents(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function money(int $cents): float
    {
        return round($cents / 100, 2);
    }

    private function fmt(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}