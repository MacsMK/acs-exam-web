{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Componente: x-subscription.card-fields (MPW-V3 §7.3, §8.5, RF-SUS-002, RF-SUS-005, ADR-058) --}}
{{-- Campos de la tarjeta (titular, número, vencimiento y CVV) compartidos por el pago y la autorización de renovación, con el consentimiento de cargo recurrente cuando aplica. --}}
@props(['consentRequired' => false, 'recurring' => true])
@php($demoExpiry = now()->addYears(2)->format('m/y'))

<div class="space-y-2 rounded-xl border border-slate-200 bg-white p-3.5">
    <p class="text-sm font-semibold text-acode-primary">Tarjetas de demostración</p>
    <p class="text-xs text-slate-700">Selecciona una tarjeta para completar los datos de prueba.</p>
    <div class="flex flex-wrap gap-2">
        <x-button type="button" variant="neutral" data-number="4242 4242 4242 4242" :data-expiry="$demoExpiry" data-cvv="123" @click="fillTestCard($el)">
            Visa aprobada (4242)
        </x-button>
        <x-button type="button" variant="neutral" data-number="5555 5555 5555 4444" :data-expiry="$demoExpiry" data-cvv="456" @click="fillTestCard($el)">
            Mastercard aprobada (4444)
        </x-button>
        <x-button type="button" variant="neutral" data-number="4000 0000 0000 0002" :data-expiry="$demoExpiry" data-cvv="123" @click="fillTestCard($el)">
            Simular rechazo (0002)
        </x-button>
    </div>
</div>

<x-form.group name="card_holder_name" label="Nombre del titular" :accessible="true" required>
    <x-form.input name="card_holder_name" :accessible="true" x-model="cardHolderName" :value="old('card_holder_name')" :aria-describedby="$errors->has('card_holder_name') ? 'card_holder_name-error' : null" maxlength="120" autocomplete="off" required />
</x-form.group>

<x-form.group name="card_number" label="Número de tarjeta" :accessible="true" required>
    <x-form.input name="card_number" :accessible="true" x-model="cardNumber" x-ref="cardNumber" @input="formatCardNumber()" :aria-describedby="$errors->has('card_number') ? 'card_number-error subscription-card-number-status' : 'subscription-card-number-status'" inputmode="numeric" maxlength="23" autocomplete="off" class="font-mono" required />
    <p id="subscription-card-number-status" class="text-xs text-slate-700" x-text="cardNumberStatus">El número de demostración debe tener entre 13 y 19 dígitos.</p>
</x-form.group>

<div class="grid gap-4 sm:grid-cols-2">
    <x-form.group name="card_expiry" label="Vigencia de la tarjeta (MM/AA)" :accessible="true" required>
        <x-form.input name="card_expiry" :accessible="true" x-model="cardExpiry" @input="formatExpiry()" :aria-describedby="$errors->has('card_expiry') ? 'card_expiry-error' : null" inputmode="numeric" maxlength="5" autocomplete="off" class="font-mono" required />
    </x-form.group>

    <x-form.group name="card_cvv" label="Código de seguridad (CVV)" :accessible="true" required>
        <x-form.input name="card_cvv" type="password" :accessible="true" x-model="cardCvv" @input="formatCvv()" :aria-describedby="$errors->has('card_cvv') ? 'card_cvv-error' : null" inputmode="numeric" maxlength="4" autocomplete="off" class="font-mono" required />
    </x-form.group>
</div>

{{-- La compra de créditos de IA es un pago único: no ofrece renovación automática (AiCreditPurchaseService). --}}
@if ($recurring)
<input type="hidden" name="authorize_recurring" value="0">
<label class="flex min-h-12 items-start gap-3 rounded-xl border border-slate-200 bg-white p-3.5 text-sm text-slate-700">
    <input type="checkbox" name="authorize_recurring" value="1" @required($consentRequired) @checked(! $consentRequired && (string) old('authorize_recurring', '0') === '1') class="mt-0.5 h-4 w-4 shrink-0 accent-acode-tech">
    <span>
        <strong>Autorizar la renovación automática mensual</strong>
        <span class="mt-1 block text-xs">Se simulará un cobro cada mes. Puedes cancelar la renovación desde Suscripción.</span>
    </span>
</label>
@endif
