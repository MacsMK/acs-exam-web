<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ResetPasswordRequest.php
 * Ubicación:      app/Http/Requests/ResetPasswordRequest.php
 * Requerimiento:  RF-AUT (Restablecimiento de contraseña web), ADR-017
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 01/12/2026
 * Descripción:    Valida el token, correo y nueva contraseña al restablecer
 *                 el acceso desde el enlace enviado por correo (MPW-V3 Tabla 18).
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Form Request para restablecer la contraseña mediante token temporal.
 *
 * @package App\Http\Requests
 */
class ResetPasswordRequest extends FormRequest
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
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * Mensajes normalizados conforme a MPW-V3 §8.11 / Tabla 18.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'El enlace de recuperación no es válido o ha expirado',
            'token.string' => 'El enlace de recuperación no es válido o ha expirado',

            'email.required' => 'El campo correo electrónico es obligatorio',
            'email.email' => 'El correo electrónico no tiene un formato válido',
            'email.max' => 'El correo electrónico no debe exceder los 255 caracteres',

            'password.required' => 'El campo contraseña es obligatorio',
            'password.string' => 'El campo contraseña no tiene un formato válido',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres',
            'password.confirmed' => 'Los campos contraseña y confirmar contraseña deben coincidir',
        ];
    }
}
