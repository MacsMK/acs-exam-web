<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SafeEcho.php
 * Ubicación:      app/Support/SafeEcho.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Escapa los valores que las vistas Blade imprimen con {{ }}.
 *                 Un arreglo, que solo llega cuando la petición fue
 *                 manipulada (por ejemplo, email[] en lugar de email), se
 *                 imprime vacío en lugar de provocar un error 500.
 * ============================================================================
 */

namespace App\Support;

/**
 * Escape seguro para las impresiones {{ }} de Blade.
 *
 * @package App\Support
 */
final class SafeEcho
{
    /**
     * Escapa un valor para imprimirlo en HTML.
     *
     * @param mixed $value Valor que la vista imprime.
     * @param bool $doubleEncode Si se vuelven a codificar las entidades existentes.
     * @return string Texto escapado; vacío cuando el valor es un arreglo.
     */
    public static function escape(mixed $value, bool $doubleEncode = true): string
    {
        if (is_array($value)) {
            return '';
        }

        return e($value, $doubleEncode);
    }
}
