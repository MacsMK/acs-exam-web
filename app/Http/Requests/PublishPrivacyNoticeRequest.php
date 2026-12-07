<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PublishPrivacyNoticeRequest.php
 * Ubicación:      app/Http/Requests/PublishPrivacyNoticeRequest.php
 * Requerimiento:  RF-ADM-016
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Valida la versión, el texto y la entrada en vigor de una
 *                 nueva versión del aviso de privacidad.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishPrivacyNoticeRequest extends FormRequest
{
    /**
     * Solo el superadministrador publica versiones del aviso.
     *
     * @return bool Resultado de la comprobación.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    /**
     * Reglas de la versión, el texto y la entrada en vigor.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'max:20', 'unique:acs_privacy_notices,version'],
            'content' => ['required', 'string'],
            'published_at' => ['required', 'date_format:Y-m-d,Y-m-d\TH:i', 'unique:acs_privacy_notices,published_at'],
        ];
    }

    /**
     * Mensajes de validación en español (MPW-V3 §8.11).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.required' => 'El campo versión es obligatorio',
            'version.string' => 'El campo versión no tiene un formato válido',
            'version.max' => 'El campo versión no debe exceder los 20 caracteres',
            'version.unique' => 'La versión ya está registrada',

            'content.required' => 'El campo texto del aviso es obligatorio',
            'content.string' => 'El campo texto del aviso no tiene un formato válido',

            'published_at.required' => 'El campo entrada en vigor es obligatorio',
            'published_at.date_format' => 'La fecha de entrada en vigor no tiene un formato válido',
            'published_at.unique' => 'Ya existe una versión con esa fecha de entrada en vigor',
        ];
    }
}
