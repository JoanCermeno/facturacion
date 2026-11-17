<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Auth\AuthenticationException;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Middleware globales o grupos
        $middleware->group('api', [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'company.active' => \App\Http\Middleware\EnsureCompanyIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {  
        // ⚠️ Errores de validación (422)
        $exceptions->render(function (ValidationException $e, $request) {
            return response()->json([
                'message' => 'Errores de validación',
                'errors'  => $e->errors(),
            ], 422);
        });

        // 🔒 No autenticado (401) — solo API; en web/Filament se redirige al login
        $exceptions->render(function (AuthenticationException $e, $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            return response()->json([
                'message' => 'No autenticado',
            ], 401);
        });

        // 🚫 Prohibido (403)
        $exceptions->render(function (AccessDeniedHttpException $e, $request) {
            return response()->json([
                'message' => 'No tienes permisos para acceder a este recurso',
            ], 403);
        });

        // 🔎 Modelo no encontrado (404)
        $exceptions->render(function (ModelNotFoundException $e, $request) {
            return response()->json([
                'message' => 'Recurso no encontrado',
            ], 404);
        });

        // 📭 Ruta no encontrada (404)
        $exceptions->render(function (NotFoundHttpException $e, $request) {
            return response()->json([
                'message' => 'Ruta no encontrada',
            ], 404);
        });

        // ❌ Método no permitido (405)
        $exceptions->render(function (MethodNotAllowedHttpException $e, $request) {
            return response()->json([
                'message' => 'Método HTTP no permitido',
            ], 405);
        });

        // 🌐 Excepción HTTP genérica (abort(403), etc.): respetar su código real.
        // Registrada DESPUÉS de las específicas (AccessDenied, NotFound, ...) y antes del 500.
        $exceptions->render(function (HttpException $e, $request) {
            if (! $request->is('api/*')) {
                return null; // Web/Filament: renderizado por defecto (páginas de error)
            }
            return response()->json([
                'message' => $e->getMessage() ?: 'Error HTTP',
            ], $e->getStatusCode(), $e->getHeaders());
        });

        // ⚡ Fallback para cualquier otro error (500) — solo API; web/Filament usa sus páginas
        $exceptions->render(function (Throwable $e, $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            return response()->json([
                'message' => 'Error interno del servidor',
                // ⚠️ Solo para desarrollo, comenta esta línea en producción
                'error'   => $e->getMessage(),
            ], 500);
        });
    })
    ->create();
