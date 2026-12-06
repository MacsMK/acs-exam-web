<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        VerifyTwoFactorRequest.php
 * Ubicación:      app/Http/Requests/VerifyTwoFactorRequest.php
 * Requerimiento:  RF-AUT-005, RF-AUT-007
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Paso 2 del login: código de un solo uso de 6 dígitos.
 *                 `user_id` es opcional (no "required"): el panel web lo
 *                 manda (campo oculto del formulario, sesión sin estado entre
 *                 paso 1 y 2) y lo usa `Auth\LoginController`, pero la API v1
 *                 móvil (`Api\V1\AuthController::twoFactor`) no lo recibe
 *                 nunca — `AuthRepository.verifyTwoFactor` del cliente
 *                 Flutter solo manda `{"code": "..."}` (MPM-V3 Tabla 12) —
 *                 así que localiza al usuario por el código vigente.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['sometimes', 'integer', 'exists:acs_users,id'],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:255'],
            'code' => ['required', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.integer' => 'El usuario no tiene un formato válido',
            'user_id.exists' => 'La opción seleccionada en usuario no es válida',
            'email.string' => 'El correo electrónico no tiene un formato válido',
            'email.email' => 'El correo electrónico no tiene un formato válido',
            'email.max' => 'El correo electrónico no debe exceder los 255 caracteres',
            'code.required' => 'El campo código de verificación es obligatorio',
            'code.digits' => 'El código de verificación debe contener 6 dígitos',
        ];
    }
}
