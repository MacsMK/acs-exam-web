<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SetSecurityHeaders.php
 * Ubicación:      app/Http/Middleware/SetSecurityHeaders.php
 * Requerimiento:  ACT-WEB-067 (encabezados de seguridad HTTP)
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Agrega a cada respuesta los encabezados que impiden
 *                 mostrar la plataforma dentro de un sitio ajeno
 *                 (clickjacking), interpretar un archivo con un tipo
 *                 distinto al declarado y enviar la URL completa a sitios
 *                 externos. El visor de comprobantes del administrador
 *                 sigue funcionando porque pertenece al mismo origen.
 * ============================================================================
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Encabezados de seguridad comunes a todas las respuestas.
 */
class SetSecurityHeaders
{
    /**
     * Encabezados aplicados cuando la respuesta no define los suyos.
     *
     * @var array<string, string>
     */
    private const HEADERS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    /**
     * Completa los encabezados de seguridad de la respuesta.
     *
     * @param Request $request Solicitud HTTP entrante.
     * @param Closure(Request): Response $next Siguiente eslabón del pipeline.
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
