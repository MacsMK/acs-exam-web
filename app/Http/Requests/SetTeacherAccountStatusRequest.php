<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SetTeacherAccountStatusRequest.php
 * Ubicación:      app/Http/Requests/SetTeacherAccountStatusRequest.php
 * Requerimiento:  RF-ADM-003, RF-ADM-004, RF-ADM-017
 * Autor:          Codex
 * Versión:        1.0.0
 * Fecha Creación: 06/12/2026
 * Descripción:    Valida el estado de acceso solicitado y su motivo.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetTeacherAccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    public function rules(): array
    {
        return [
            'account_status' => ['required', 'string', 'in:active,suspended'],
            'account_status_reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_status.required' => 'El campo estado de cuenta es obligatorio',
            'account_status.string' => 'El estado de cuenta no tiene un formato válido',
            'account_status.in' => 'La opción seleccionada en estado de cuenta no es válida',
            'account_status_reason.required' => 'El campo motivo de cambio de estado es obligatorio',
            'account_status_reason.string' => 'El motivo de cambio de estado no tiene un formato válido',
            'account_status_reason.max' => 'El campo motivo de cambio de estado no debe exceder los 500 caracteres',
        ];
    }
}
