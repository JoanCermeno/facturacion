<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Http\Request;

/**
 * Estado de cuenta de un cliente (S7): facturas a crédito, saldos por moneda
 * y total en moneda base. Solo lectura.
 */
class CustomerAccountController extends Controller
{
    /**
     * GET /customers/{id}/account
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        abort_unless($user->company_id, 403, 'Tu usuario no pertenece a una empresa.');

        // 404 si el cliente no existe o es de otra empresa
        $customer = Customer::where('company_id', $user->company_id)->findOrFail($id);

        $sales = Sale::with(['invoice', 'creditPaymentApplications'])
            ->where('company_id', $user->company_id)
            ->where('client_id', $customer->id)
            ->where('payment_type', 'credito')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $currencies = Currency::where('company_id', $user->company_id)->get()->keyBy('id');

        $invoices = $sales->map(fn (Sale $sale) => [
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice
                ? 'FAC-' . str_pad($sale->invoice->invoice_number, 6, '0', STR_PAD_LEFT)
                : null,
            'date' => $sale->created_at?->toIso8601String(),
            'due_date' => $sale->due_date?->toDateString(),
            'total' => $sale->total,
            'paid_amount' => $sale->paid_amount,
            'balance' => $sale->balance,
            'status' => $sale->credit_status,
            'currency_id' => $sale->currency_id,
            'code' => $currencies->get($sale->currency_id)?->symbol,
        ])->values();

        // Saldos por moneda: nunca se mezclan monedas distintas
        $balances = $sales->groupBy('currency_id')->map(function ($group, $currencyId) use ($currencies) {
            return [
                'currency_id' => (int) $currencyId,
                'code' => $currencies->get($currencyId)?->symbol,
                'balance' => round($group->sum('balance'), 2),
            ];
        })->values();

        return response()->json([
            'data' => [
                'customer' => [
                    'id' => $customer->id,
                    'id_card' => $customer->id_card,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'address' => $customer->address,
                    'phone' => $customer->phone,
                ],
                'invoices' => $invoices,
                'balances_by_currency' => $balances,
                'balance_total_base' => $this->totalInBase($balances, $currencies),
            ],
        ]);
    }

    /** Suma los saldos convertidos a moneda base; null si alguna moneda no se puede convertir. */
    private function totalInBase($balances, $currencies): ?float
    {
        $total = 0.0;

        foreach ($balances as $row) {
            $currency = $currencies->get($row['currency_id']);

            if (! $currency) {
                return null;
            }

            if ($currency->is_base) {
                $total += $row['balance'];
                continue;
            }

            if ($currency->exchange_rate <= 0) {
                return null;
            }

            try {
                $total += $currency->convertToBase($row['balance']);
            } catch (\Throwable) {
                return null;
            }
        }

        return round($total, 2);
    }
}