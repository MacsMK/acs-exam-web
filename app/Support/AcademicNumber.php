<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AcademicNumber.php
 * Ubicación:      app/Support/AcademicNumber.php
 * Requerimiento:  RF-EXA-009, RF-EVA-006, RF-CAL-005, RF-CAL-009
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 24/11/2026
 * Descripción:    Reglas de validación y normalización de los números
 *                 académicos que captura el docente (puntos, ponderaciones y
 *                 calificaciones): enteros o decimales con hasta dos cifras.
 * ============================================================================
 */

namespace App\Support;

final class AcademicNumber
{
    public const INTEGER = 'regex:/\A[0-9]+\z/';

    public const DECIMAL = 'regex:/\A[0-9]+(?:\.[0-9]{1,2})?\z/';

    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? str_replace(',', '.', trim($value)) : $value;
    }

    public static function forInput(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/\A[0-9]+\.[0-9]+\z/', $value) === 1) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return $value;
    }
}
