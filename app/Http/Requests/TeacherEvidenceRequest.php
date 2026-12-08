<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TeacherEvidenceRequest.php
 * Ubicación:      app/Http/Requests/TeacherEvidenceRequest.php
 * Requerimiento:  RF-AUT-001, RNF-SEG-007, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Validación documental común al registro docente y al
 *                 reenvío tras un rechazo: nombre de la institución (hasta
 *                 150 caracteres, con al menos una letra) y comprobante PDF,
 *                 JPG o PNG de hasta 5 MB.
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Rules\TeacherVerificationDocument;
use Illuminate\Foundation\Http\FormRequest;

/** Validación documental común al registro docente y al reenvío tras un rechazo. */
abstract class TeacherEvidenceRequest extends FormRequest
{
    public const INSTITUTION_MAX_LENGTH = 150;

    // Compartido con el atributo HTML pattern. Admite nombres como «CBTis N° 122».
    public const INSTITUTION_PATTERN = '(?=.*\p{L})[\p{L}\p{M}\p{N}\p{Zs}\p{P}&+°№]+';

    public const INSTITUTION_FORMAT_MESSAGE = 'El campo institución educativa no tiene un formato válido';

    public const INSTITUTION_REQUIRED_MESSAGE = 'El campo institución educativa es obligatorio';

    public const DOCUMENT_REQUIRED_MESSAGE = 'El campo comprobante de acreditación docente es obligatorio';

    /** @return array<string, array> */
    protected function evidenceRules(string ...$presence): array
    {
        return [
            'institution_name' => [
                'bail', ...$presence, 'string', 'max:'.self::INSTITUTION_MAX_LENGTH,
                'regex:/\A'.self::INSTITUTION_PATTERN.'\z/u',
            ],
            'educational_level' => ['nullable', 'string', 'in:secundaria,media_superior,superior,capacitacion,otro'],
            'professional_license' => ['nullable', 'string', 'regex:/^[0-9]{7,8}$/'],
            'credential_type' => ['nullable', 'string', 'in:institutional_id,employment_letter,official_schedule'],
            'verification_document' => [
                'bail', ...$presence, 'file', 'max:'.TeacherVerificationDocument::MAX_KIB,
                new TeacherVerificationDocument(),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'institution_name.required' => self::INSTITUTION_REQUIRED_MESSAGE,
            'institution_name.required_without' => self::INSTITUTION_REQUIRED_MESSAGE,
            'institution_name.string' => self::INSTITUTION_FORMAT_MESSAGE,
            'institution_name.regex' => self::INSTITUTION_FORMAT_MESSAGE,
            'institution_name.max' => 'El campo institución educativa no debe exceder los 150 caracteres',
            'educational_level.string' => 'El nivel educativo no tiene un formato válido',
            'educational_level.in' => 'La opción seleccionada en nivel educativo no es válida',
            'professional_license.string' => 'La cédula profesional no tiene un formato válido',
            'professional_license.regex' => 'La cédula profesional no tiene un formato válido',
            'credential_type.string' => 'El tipo de comprobante no tiene un formato válido',
            'credential_type.in' => 'La opción seleccionada en tipo de comprobante no es válida',
            'verification_document.required' => self::DOCUMENT_REQUIRED_MESSAGE,
            'verification_document.required_without' => self::DOCUMENT_REQUIRED_MESSAGE,
            'verification_document.uploaded' => 'No se pudo cargar el comprobante de acreditación docente, verifica que no supere 5 MB',
            'verification_document.file' => TeacherVerificationDocument::FORMAT_MESSAGE,
            'verification_document.max' => TeacherVerificationDocument::SIZE_MESSAGE,
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['institution_name', 'educational_level', 'professional_license', 'credential_type'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $value = trim($value);
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }
}
