{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/_scheduled-change.blade.php (MPW-V3 §§6.9, 7.3, 8, RF-SUS-016 (DE-06), ADR-071) --}}
{{-- Aviso de la reducción de plan programada, con destino, tarifa y fecha de corte, y la opción de conservar el plan actual. --}}
@if ($currentSubscription?->scheduledPackage && ! $isSuspendedSubscription)
    @php
        $destination = $currentSubscription->scheduledPackage;
        $scheduled = $currentSubscription->plan_change_status === \App\Models\TeacherSubscription::CHANGE_SCHEDULED;
    @endphp
    <x-card class="min-w-0" padding="p-4 sm:p-6">
        <x-section-header :title="$scheduled ? 'Reducción programada' : 'Cambio de plan pendiente'" :institutional="true" />
        <p class="mt-3 font-semibold text-acode-primary">{{ $destination->name }} · ${{ number_format((float) $currentSubscription->scheduled_monthly_price, 2) }} MXN mensuales</p>
        @if ($scheduled && $currentSubscription->canSchedulePlanChange())
            <p class="mt-1 text-sm text-slate-700">Al terminar tu periodo el {{ $expiresAt->format('d/m/Y H:i') }} revisaremos los cupos. Si persiste un excedente, terminará el periodo sin nuevo cobro.</p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                @if ($destination->is_active)
                    <x-button :href="route('teacher.subscription.change', $destination)" variant="neutral">Revisar cupos</x-button>
                @endif
                <form action="{{ route('teacher.subscription.cancel-change', $destination) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="effective_at" value="{{ $expiresAt->getTimestamp() }}">
                    <x-button type="submit" variant="neutral">
                        @if ($currentSubscription->renewsAutomatically())
                            Cancelar reducción y renovar {{ $previousPackage->name }} por ${{ number_format((float) $previousPackage->monthly_price, 2) }} MXN
                        @else
                            Cancelar reducción
                        @endif
                    </x-button>
                </form>
            </div>
        @elseif ($scheduled && $currentSubscription->renewsAutomatically())
            <p class="mt-1 text-sm text-slate-700">La renovación de {{ $destination->name }} está pendiente de cobro.</p>
        @else
            <p class="mt-1 text-sm text-slate-700">
                @if ($currentSubscription->plan_change_status === \App\Models\TeacherSubscription::CHANGE_BLOCKED)
                    El uso de tu cuenta o las condiciones del paquete cambiaron. Terminó el periodo sin un nuevo cobro. Revisa los cupos y el precio antes de contratar.
                @else
                    Terminó el periodo pagado. Para activar tu siguiente plan, completa el pago.
                @endif
            </p>
            @if ($canCheckout && $destination->is_active)
                <x-button class="mt-3" :href="route('teacher.subscription.checkout', $destination)" variant="primary">Revisar y pagar {{ $destination->name }}</x-button>
            @endif
        @endif
    </x-card>
@endif
