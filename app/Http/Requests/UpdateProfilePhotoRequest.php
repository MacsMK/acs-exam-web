<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        UpdateProfilePhotoRequest.php
 * Ubicación:      app/Http/Requests/UpdateProfilePhotoRequest.php
 * Requerimiento:  RF-AUT-014
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 19/11/2026
 * Descripción:    Valida la nueva fotografía del estudiante: JPG o PNG de
 *                 hasta 5 MB, con mensajes conforme a MPW-V3 Tabla 18.
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Rules\ReadableProfilePhoto;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'student';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png', 'max:5120', new ReadableProfilePhoto()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'El campo fotografía es obligatorio',
            'photo.file' => 'La fotografía no tiene un formato válido',
            'photo.mimes' => 'La fotografía debe ser una imagen JPG o PNG',
            'photo.max' => 'La fotografía no debe exceder los 5 MB',
            // El archivo no llegó completo: casi siempre excede upload_max_filesize del servidor.
            'photo.uploaded' => 'La fotografía no debe exceder los 5 MB',
        ];
    }
}
