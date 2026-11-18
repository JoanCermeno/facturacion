<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentMethodController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;

        $methods = PaymentMethod::where('company_id', $companyId)
            ->with('currency')
            ->get();

        return response()->json($methods);
    }

    public function store(Request $request)
    {
        $companyId = $request->user()->company_id;

        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'description' => 'required|string|max:255',
            'currency_id' => ['required', Rule::exists('currencies', 'id')->where('company_id', $companyId)],
            'status' => 'in:activo,inactivo',
            'requires_reference' => 'sometimes|boolean',
        ]);

        // Verificar duplicados por empresa
        $exists = PaymentMethod::where('company_id', $companyId)
            ->where('code', $validated['code'])
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'Ya existe un método de pago con ese código en esta empresa.'], 422);
        }

        $validated['company_id'] = $companyId;

        $paymentMethod = PaymentMethod::create($validated);
        // refresh() trae los valores por defecto de la base (requires_reference = false)
        $paymentMethod->refresh();

        return response()->json($paymentMethod->load('currency'), 201);
    }

    public function show(Request $request, $id)
    {
        $companyId = $request->user()->company_id;

        $method = PaymentMethod::where('company_id', $companyId)
            ->with('currency')
            ->findOrFail($id);

        return response()->json($method);
    }

    public function update(Request $request, $id)
    {
        $companyId = $request->user()->company_id;

        $paymentMethod = PaymentMethod::where('company_id', $companyId)
            ->findOrFail($id);

        $validated = $request->validate([
            'code' => 'sometimes|required|string|max:50',
            'description' => 'sometimes|required|string|max:255',
            'currency_id' => ['sometimes', 'required', Rule::exists('currencies', 'id')->where('company_id', $companyId)],
            'status' => 'sometimes|in:activo,inactivo',
            'requires_reference' => 'sometimes|boolean',
        ]);

        if (isset($validated['code'])) {
            $exists = PaymentMethod::where('company_id', $companyId)
                ->where('code', $validated['code'])
                ->where('id', '!=', $paymentMethod->id)
                ->exists();

            if ($exists) {
                return response()->json(['message' => 'Ese código ya está en uso en esta empresa.'], 422);
            }
        }

        $paymentMethod->update($validated);

        return response()->json($paymentMethod->load('currency'));
    }

    public function destroy(Request $request, $id)
    {
        $companyId = $request->user()->company_id;

        $paymentMethod = PaymentMethod::where('company_id', $companyId)
            ->findOrFail($id);

        $paymentMethod->delete();

        return response()->json(['message' => 'Método de pago eliminado correctamente.']);
    }
}