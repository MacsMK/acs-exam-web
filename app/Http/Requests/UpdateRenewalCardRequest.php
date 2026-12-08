<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        UpdateRenewalCardRequest.php
 * Ubicación:      app/Http/Requests/UpdateRenewalCardRequest.php
 * Requerimiento:  RF-SUS-005, RF-SUS-013, ADR-058, ADR-071
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Valida la tarjeta de renovación (titular, número,
 *                 vencimiento y CVV), el consentimiento de cargo recurrente y
 *                 el contexto del formulario.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Support\Arr;

class UpdateRenewalCardRequest extends ProcessSubscriptionCheckoutRequest
{
    protected function prepareForValidation(): void
    {
        // Esta operación siempre es de tarjeta y solo está disponible desde Mi suscripción.
        $this->merge(['payment_method' => 'card', 'onboarding_overlay' => false]);
        parent::prepareForValidation();
    }

    public function rules(): array
    {
        return Arr::only(parent::rules(), ['card_holder_name', 'card_number', 'card_expiry', 'card_cvv']) + [
            'authorize_recurring' => ['accepted'],
            'card_context' => ['required', 'string', 'size:64'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'authorize_recurring.accepted' => 'Debes autorizar la renovación automática mensual',
            'card_context.*' => 'Vuelve a abrir el formulario para verificar la suscripción',
        ];
    }
}
