<?php

declare(strict_types=1);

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
