<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        IgnoreArrayQueryParameters.php
 * Ubicación:      app/Http/Middleware/IgnoreArrayQueryParameters.php
 * Requerimiento:  ACT-WEB-066 (robustez ante parámetros manipulados)
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Descarta los parámetros de consulta enviados como arreglo
 *                 (por ejemplo ?search[]=x) en las peticiones GET del panel
 *                 web. Los filtros y formularios de consulta solo envían
 *                 texto, y un arreglo manipulado en la URL provocaba un
 *                 error 500 al convertirse en cadena.
 * ============================================================================
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mantiene solo los parámetros de consulta escalares en las peticiones de lectura.
 */
class IgnoreArrayQueryParameters
{
    /**
     * Elimina de la consulta los valores con forma de arreglo antes de llegar al controlador.
     *
     * @param Request $request Solicitud HTTP entrante.
     * @param Closure(Request): Response $next Siguiente eslabón del pipeline.
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            $query = $request->query->all();
            $scalar = array_filter($query, fn (mixed $value): bool => ! is_array($value));

            if (count($scalar) !== count($query)) {
                $request->query->replace($scalar);
            }
        }

        return $next($request);
    }
}
