<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        EnsureUserIsActive.php
 * Ubicación:      app/Http/Middleware/EnsureUserIsActive.php
 * Requerimiento:  RF-ADM-003, RF-AUT-003, RNF-SEG-003
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 27/11/2026
 * Descripción:    Bloquea de inmediato cualquier petición de una cuenta
 *                 suspendida, cierra su sesión web y redirige al login.
 * ============================================================================
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impide que un usuario suspendido continúe operando con una sesión previa.
 */
class EnsureUserIsActive
{
    /**
     * Verifica que el usuario autenticado mantenga su cuenta activa.
     *
     * @param Request $request Solicitud HTTP entrante.
     * @param Closure(Request): Response $next Siguiente eslabón del pipeline.
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        $message = 'Tu cuenta está suspendida. Comunícate con el administrador.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'code' => 403,
                'message' => $message,
                'data' => null,
                'errors' => ['account_suspended' => [$message]],
            ], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('auth.login.show')
            ->withErrors(['account_suspended' => $message]);
    }
}
