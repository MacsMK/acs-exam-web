<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ManipulatedInput.php
 * Ubicación:      app/Support/ManipulatedInput.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Identifica los errores de tipo provocados por un campo que
 *                 llega como arreglo en una petición manipulada (por ejemplo,
 *                 title[] en lugar de title), para responder con la página
 *                 400 institucional o la envoltura de la API en lugar de un
 *                 error 500. El error se sigue reportando en la bitácora.
 * ============================================================================
 */

namespace App\Support;

use ErrorException;
use Illuminate\Http\Request;
use Throwable;
use TypeError;

/**
 * Reconoce las fallas causadas por datos enviados con un tipo no esperado.
 */
final class ManipulatedInput
{
    /**
     * Indica si la excepción proviene de un arreglo recibido donde se esperaba texto.
     *
     * @param Throwable $e Excepción no capturada.
     * @param Request $request Petición en curso.
     * @return bool
     */
    public static function caused(Throwable $e, Request $request): bool
    {
        if (! ($e instanceof TypeError || $e instanceof ErrorException)) {
            return false;
        }

        $message = $e->getMessage();
        $isArrayError = str_contains($message, 'array given')
            || str_contains($message, 'Array to string conversion');

        if (! $isArrayError) {
            return false;
        }

        $oldInput = $request->hasSession() ? $request->session()->getOldInput() : [];

        return self::containsArray($request->all()) || self::containsArray($oldInput);
    }

    /**
     * Indica si algún valor de primer nivel es un arreglo.
     *
     * @param array<string, mixed> $input Datos de la petición o de la sesión.
     * @return bool
     */
    private static function containsArray(array $input): bool
    {
        foreach ($input as $value) {
            if (is_array($value)) {
                return true;
            }
        }

        return false;
    }
}
