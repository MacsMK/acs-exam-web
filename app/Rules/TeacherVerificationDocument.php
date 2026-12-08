<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TeacherVerificationDocument.php
 * Ubicación:      app/Rules/TeacherVerificationDocument.php
 * Requerimiento:  RF-AUT-001, RNF-SEG-007, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Formatos del comprobante docente admitidos en la carga y el
 *                 almacenamiento privado: PDF, JPG o PNG de hasta 5 MB, con
 *                 extensión correspondiente al tipo MIME detectado por el
 *                 servidor.
 * ============================================================================
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** Formatos del comprobante docente admitidos en la carga y el almacenamiento privado. */
final class TeacherVerificationDocument implements ValidationRule
{
    public const MAX_KIB = 5120;

    public const FORMAT_MESSAGE = 'El comprobante de acreditación docente no tiene un formato válido';

    public const SIZE_MESSAGE = 'El tamaño del comprobante de acreditación docente debe ser menor o igual que 5 MB';

    /** La primera extensión de cada formato es la que se utiliza en el disco privado. */
    private const EXTENSIONS_BY_MIME = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ];

    /** @return list<string> */
    public static function acceptedExtensions(): array
    {
        return array_merge(...array_values(self::EXTENSIONS_BY_MIME));
    }

    public static function storageExtension(?string $mime): ?string
    {
        return self::EXTENSIONS_BY_MIME[$mime][0] ?? null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! in_array(
            strtolower($value->getClientOriginalExtension()),
            self::EXTENSIONS_BY_MIME[$value->getMimeType()] ?? [],
            true,
        )) {
            $fail(self::FORMAT_MESSAGE);
        }
    }
}
