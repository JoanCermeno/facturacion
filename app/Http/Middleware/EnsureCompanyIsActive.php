<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyIsActive
{
    /**
     * Corta el acceso a la API cuando la empresa del usuario autenticado
     * está suspendida o superó su fecha de corte (mensualidad vencida).
     *
     * Contrato con el frontend (pos-system-app):
     * 402 { message, company_status, valid_until }
     *
     * El superadmin no pasa por la API (entra por Filament) y se omite
     * defensivamente; un usuario sin empresa no tiene suscripción que cobrar.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->is_superadmin || $user->company === null) {
            return $next($request);
        }

        $company = $user->company;

        $isSuspended = $company->status === 'suspended';
        // La fecha de corte incluye el día: vence a partir del día siguiente.
        $isExpired = $company->valid_until !== null
            && $company->valid_until->startOfDay()->lt(now()->startOfDay());

        if ($isSuspended || $isExpired) {
            return response()->json([
                'message' => 'Servicio suspendido: mensualidad pendiente. Contacte al proveedor del sistema.',
                'company_status' => $company->status,
                'valid_until' => $company->valid_until?->toDateString(),
            ], 402);
        }

        return $next($request);
    }
}
