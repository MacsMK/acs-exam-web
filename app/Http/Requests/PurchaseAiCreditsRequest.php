<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PurchaseAiCreditsRequest.php
 * Ubicación:      app/Http/Requests/PurchaseAiCreditsRequest.php
 * Requerimiento:  RF-IAR-008
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Valida la cantidad de paquetes de créditos de IA y los datos
 *                 de la tarjeta con las mismas reglas del pago de suscripción.
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Services\AiCreditPurchaseService;
use Illuminate\Support\Arr;

class PurchaseAiCreditsRequest extends ProcessSubscriptionCheckoutRequest
{
    /**
     * La compra solo se paga con tarjeta.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['payment_method' => 'card']);
        parent::prepareForValidation();
    }

    /**
     * Reglas de la cantidad y de la tarjeta.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['payment_method', 'card_holder_name', 'card_number', 'card_expiry', 'card_cvv']) + [
            'packs' => ['required', 'integer', 'min:1', 'max:'.AiCreditPurchaseService::MAX_PACKS],
        ];
    }

    /**
     * Mensajes de validación en español (MPW-V3 §8.11).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'packs.required' => 'El campo cantidad de paquetes es obligatorio',
            'packs.integer' => 'El campo cantidad de paquetes debe ser un número entero',
            'packs.min' => 'El campo cantidad de paquetes debe ser mayor o igual que 1',
            'packs.max' => 'El campo cantidad de paquetes debe ser menor o igual que '.AiCreditPurchaseService::MAX_PACKS,
        ];
    }
}
