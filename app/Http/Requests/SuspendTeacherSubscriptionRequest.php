<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SuspendTeacherSubscriptionRequest.php
 * Ubicación:      app/Http/Requests/SuspendTeacherSubscriptionRequest.php
 * Requerimiento:  RF-SUS-005, RF-ADM-017, RF-ADM-018
 * Autor:          Codex
 * Versión:        1.0.0
 * Fecha Creación: 06/12/2026
 * Descripción:    Valida la suscripción y el motivo de suspensión por impago.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SuspendTeacherSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    public function rules(): array
    {
        return [
            'subscription_id' => ['required', 'integer'],
            'nonpayment_reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'subscription_id.required' => 'El campo suscripción es obligatorio',
            'subscription_id.integer' => 'La suscripción no tiene un formato válido',
            'nonpayment_reason.required' => 'El campo motivo de suspensión por impago es obligatorio',
            'nonpayment_reason.string' => 'El motivo de suspensión por impago no tiene un formato válido',
            'nonpayment_reason.max' => 'El campo motivo de suspensión por impago no debe exceder los 500 caracteres',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.operations.teacher', $this->route('teacher'));
    }
}
