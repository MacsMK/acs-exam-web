{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/_renewal-method.blade.php (MPW-V3 §§6.9, 7.3, 8, RF-SUS-005, RF-SUS-014, ADR-071) --}}
{{-- Medio de pago de la renovación y siguiente cobro en «Mi suscripción». --}}
<section aria-labelledby="renewal-method-title" class="space-y-3 border-t border-slate-200 pt-4">
    <h3 id="renewal-method-title" class="font-semibold text-acode-primary">Medio de pago para renovación</h3>
    @if ($currentSubscription->renewsAutomatically())
        <dl class="space-y-2 text-sm">
            <div class="flex flex-wrap justify-between gap-x-3">
                <dt>Tarjeta domiciliada</dt>
                <dd class="font-semibold">{{ $currentSubscription->maskedCard() }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-x-3">
                <dt>{{ $nextRenewalAttemptAt ? 'Próximo intento de cobro' : 'Próximo cobro' }}</dt>
                <dd class="font-semibold tabular-nums">{{ ($nextRenewalAttemptAt ?? $nextChargeAt)?->format('d/m/Y') }}</dd>
            </div>
        </dl>
    @else
        <p class="text-sm text-slate-700">Sin cobro automático</p>
    @endif
    <x-button :href="route('teacher.subscription.card.edit')" variant="neutral">
        {{ $currentSubscription->renewsAutomatically() ? 'Cambiar tarjeta' : 'Autorizar tarjeta' }}
    </x-button>
</section>
