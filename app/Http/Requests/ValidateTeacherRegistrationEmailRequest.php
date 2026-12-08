<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ValidateTeacherRegistrationEmailRequest.php
 * Ubicación:      app/Http/Requests/ValidateTeacherRegistrationEmailRequest.php
 * Requerimiento:  RF-AUT-001, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Valida el formato y el dominio del correo antes del paso de
 *                 acreditación del registro docente (MPW-V3 §8.10.6 y Tabla
 *                 18); la unicidad se comprueba en el envío definitivo.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Valida el correo antes de la acreditación docente (MPW-V3 §8.10.6 y Tabla 18). */
class ValidateTeacherRegistrationEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['email' => RegisterTeacherRequest::EMAIL_RULES];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return RegisterTeacherRequest::EMAIL_MESSAGES;
    }
}
