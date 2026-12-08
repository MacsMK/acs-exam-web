{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: admin/operations/teacher.blade.php (MPW-V3 §4.1.2) --}}
@extends('layouts.app')
@section('title', 'Operaciones de la cuenta')
@section('content')
    <x-section-header title="Operaciones de la cuenta" :subtitle="$teacher->email" />
    <div class="space-y-5">
        <x-card>
            <h2 class="text-sm font-semibold text-acode-primary">Suscripción y pagos</h2>
            @if ($subscription)
                <p class="mt-2 text-sm">{{ $subscription->package->name }} · {{ $subscription->serviceStatusLabel() }}</p>
                <p class="text-sm">Pago: {{ $subscription->paymentStatusLabel() }}</p>
                @if ($subscription->expires_at)
                    <p class="text-sm">Vigencia hasta {{ $subscription->expires_at->format('d/m/Y H:i') }}</p>
                @endif
                @if ($subscription->nextChargeAt())
                    <p class="text-sm">Cobro previsto el {{ $subscription->nextChargeAt()->format('d/m/Y') }}</p>
                @else
                    <p class="text-sm">Sin cobro programado</p>
                @endif
                @if ($teacher->isVerifiedTeacher() && $subscription->canBeSuspendedForNonpayment())
                    <form method="POST" action="{{ route('admin.teachers.subscription.suspend', $teacher) }}" x-data x-cloak
                        @submit.prevent="
                            const message = 'Se suspenderán las capacidades de la suscripción. El docente podrá regularizar el pago si su cuenta sigue habilitada.';
                            const form = $el;
                            if (window.AcodeAlert) {
                                window.AcodeAlert.confirm({ title: '¿Suspender suscripción por impago?', text: message, confirmButtonText: 'Suspender suscripción', isDanger: true, onConfirm: () => form.submit() });
                            } else if (window.confirm(message)) {
                                form.submit();
                            }
                        " class="mt-4 max-w-lg space-y-3" data-validation-es>
                        @csrf
                        <input type="hidden" name="subscription_id" value="{{ $subscription->id }}">
                        <x-form.group name="nonpayment_reason" label="Motivo de suspensión por impago" required>
                            <x-form.textarea name="nonpayment_reason" rows="2" maxlength="500" required />
                        </x-form.group>
                        <x-button type="submit" variant="danger" size="sm">Suspender suscripción por impago</x-button>
                    </form>
                @endif
            @else
                <p class="mt-2 text-sm">{{ $teacher->isVerifiedTeacher() ? 'Sin suscripción de pago' : 'Sin plan' }}</p>
            @endif

            <h3 class="mt-4 text-sm font-semibold">Operaciones de pago</h3>
            <ul class="my-2 space-y-1 text-sm">
                @forelse ($payments as $payment)
                    <li>{{ ($payment->paid_at ?? $payment->created_at)->format('d/m/Y H:i') }} · {{ $payment->conceptLabel() }} · {{ $payment->package->name }}
                        · {{ $payment->statusLabel() }} · ${{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}
                        · {{ $payment->reference_code }} · {{ $payment->maskedPaymentSummary() }}</li>
                @empty
                    <li>Sin operaciones de pago registradas</li>
                @endforelse
            </ul>
            {{ $payments->links() }}
        </x-card>
        <x-card>
            <h2>Prueba gratuita</h2>
            @foreach (['group' => 'Grupo', 'exam' => 'Examen'] as $key => $label)
                @php($usedAt = $teacher->getAttribute('trial_'.$key.'_used_at'))
                <p>{{ $label }} · {{ $usedAt?->format('d/m/Y H:i') ?? ($teacher->trial_history_complete ? 'Sin consumo' : 'Sin registro comprobable anterior') }}</p>
            @endforeach
        </x-card>
        <x-card>
            <h2>Operación de grupos y aplicaciones</h2>
            @forelse ($groups as $group)
                <p>Grupo #{{ $group->id }} · {{ $group->trashed() ? 'Eliminado' : ($group->is_closed ? 'Cerrado' : 'Abierto') }}</p>
            @empty
                <p>Sin grupos registrados</p>
            @endforelse
            {{ $groups->links() }}
            @forelse ($exams as $exam)
                <p>Examen #{{ $exam->id }} · {{ ['draft' => 'Borrador', 'scheduled' => 'Programado', 'active' => 'En aplicación', 'closed' => 'Cerrado'][$exam->operationalStatus()] }}
                    · Grupos {{ $exam->groups->pluck('id')->join(', ') ?: 'Sin asignar' }}</p>
            @empty
                <p>Sin exámenes registrados</p>
            @endforelse
            {{ $exams->links() }}
        </x-card>
        <x-card>
            <h2>Créditos de IA</h2>
            <p>Saldo disponible · {{ $credits['is_unlimited'] ? 'Ilimitado' : $credits['remaining'] }}</p>
            <p>{{ $credits['cycle_label'] }}</p>
            <h3>Consumos registrados</h3>
            @forelse ($movements as $movement)
                <p>{{ $movement->created_at->format('d/m/Y H:i') }} · {{ $movement->credits_consumed }} créditos</p>
            @empty
                <p>Sin movimientos de consumo</p>
            @endforelse
            {{ $movements->links() }}
            {{-- Compras de créditos aparte del paquete (RF-IAR-008, RF-ADM-010) --}}
            <h3>Compras de créditos</h3>
            @forelse ($creditPurchases as $purchase)
                <p>{{ $purchase->created_at->format('d/m/Y H:i') }} · {{ $purchase->credits }} créditos · Saldo {{ $purchase->credits_remaining }}
                    · ${{ number_format((float) $purchase->amount, 2) }} {{ $purchase->currency }} · {{ $purchase->paymentTransaction?->reference_code }}</p>
            @empty
                <p>Sin compras de créditos</p>
            @endforelse
            {{-- Abonos mensuales por ciclo; los créditos no utilizados no se acumulan (RF-IAR-009, RF-ADM-010) --}}
            <h3>Renovaciones de créditos por ciclo</h3>
            @forelse ($creditCycles as $cycle)
                <p>{{ $cycle['starts_at']->format('d/m/Y') }} – {{ $cycle['ends_at']->format('d/m/Y') }} · Abono {{ $cycle['credited'] }} créditos
                    · Consumidos {{ $cycle['used'] }} · {{ $cycle['is_current'] ? 'Ciclo vigente' : 'No utilizados sin acumular: ' . $cycle['unused'] }}</p>
            @empty
                <p>{{ $credits['is_unlimited'] ? 'El paquete tiene créditos ilimitados; no hay abonos por ciclo' : 'Sin abonos por ciclo: la cuenta no tiene un paquete de pago con cuota mensual' }}</p>
            @endforelse
        </x-card>
    </div>
@endsection
