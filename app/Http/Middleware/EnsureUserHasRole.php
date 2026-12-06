<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        EnsureUserHasRole.php
 * Ubicación:      app/Http/Middleware/EnsureUserHasRole.php
 * Requerimiento:  RNF-SEG-003
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Restringe una ruta a uno o más roles de acs_users
 *                 (super_admin, teacher, student). Uso:
 *                 ->middleware('role:teacher').
 * ============================================================================
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            abort(403, 'No tienes permiso para acceder a este recurso.');
        }

        return $next($request);
    }
}
