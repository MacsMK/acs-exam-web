{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/change.blade.php (MPW-V3 §7.3, §7.8.2, §8.5, RF-SUS-016 (DE-06), ADR-071) --}}
{{-- Revisión de la reducción de plan: paquete destino, precio, fecha de corte y excedentes antes de confirmar. --}}
@extends('layouts.app')

@section('title', 'Revisar cambio de plan')

@section('content')
<div class="max-w-3xl space-y-5">
    <x-page-header :title="'Revisar cambio a '.$package->name" :institutional="true">
        <x-slot:actions>
            <x-button :href="route('teacher.subscription.index')" variant="neutral">Volver a Mi suscripción</x-button>
        </x-slot:actions>
    </x-page-header>
    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-600">Plan vigente</dt><dd class="font-semibold text-acode-primary">{{ $current->subscriptionPackage->name }}</dd></div>
            <div><dt class="text-slate-600">Nuevo plan</dt><dd class="font-semibold text-acode-primary">{{ $package->name }}</dd></div>
            <div><dt class="text-slate-600">Fin del periodo pagado</dt><dd class="font-semibold text-acode-primary">{{ $current->expires_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt class="text-slate-600">Nuevo precio mensual</dt><dd class="font-semibold text-acode-primary">${{ number_format((float) $package->monthly_price, 2) }} MXN</dd></div>
        </dl>
    </x-card>
    <x-card>
        <div class="mb-5 overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700">
                <caption class="mb-2 text-left font-semibold text-acode-primary">Uso de la cuenta y cupos de {{ $package->name }}</caption>
                <thead><tr class="border-b border-slate-200"><th scope="col" class="py-2">Recurso</th><th scope="col" class="px-2">En uso</th><th scope="col" class="px-2">Cupo nuevo</th></tr></thead>
                <tbody>
                    @foreach (['groups' => 'Grupos activos', 'questions' => 'Reactivos en el banco', 'exams' => 'Exámenes vigentes o programados'] as $key => $label)
                        <tr class="border-b border-slate-100">
                            <th scope="row" class="py-2 font-normal">{{ $label }}</th>
                            <td class="px-2 tabular-nums">{{ number_format($fit['quotas'][$key]['used']) }}</td>
                            <td class="px-2 tabular-nums">{{ $fit['quotas'][$key]['limit'] === null ? 'Ilimitado' : number_format($fit['quotas'][$key]['limit']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-sm text-slate-700">Cada grupo activo admite hasta {{ number_format($seatsPerGroup) }} alumnos inscritos con el nuevo plan. Los créditos de IA consumidos corresponden a su ciclo de uso.</p>
        </div>
        @include('teacher.subscription._plan-fit')
        @if ($fit['compatible'])
            <p class="font-semibold text-acode-primary">Tu cuenta cumple los cupos de {{ $package->name }}.</p>
        @endif
        <p class="mt-3 text-sm text-slate-700">Al vencimiento se revisarán de nuevo los cupos. Si hay excedentes, terminará el periodo pagado sin nuevos cobros. Tus grupos, matrículas, reactivos y resultados se conservan.</p>
        <p class="mt-2 text-sm text-slate-700">
            @if ($current->renewsAutomatically())
                Si la cuenta cumple los cupos, se cobrará el nuevo importe a tu tarjeta domiciliada. El plan cambiará cuando se apruebe el pago.
            @else
                Al vencer recibirás la indicación para pagar el siguiente periodo desde Mi suscripción.
            @endif
        </p>
        @if ($fit['compatible'] && $current->scheduled_package_id === null)
            <form class="mt-4 space-y-4" method="POST" action="{{ route('teacher.subscription.schedule-change', $package) }}" data-validation-es>
                @csrf
                <input type="hidden" name="monthly_price" value="{{ $package->monthly_price }}">
                <input type="hidden" name="effective_at" value="{{ $current->expires_at->getTimestamp() }}">
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="confirm_change" value="1" required class="mt-1 rounded">
                    Confirmo el cambio a {{ $package->name }} por ${{ number_format((float) $package->monthly_price, 2) }} MXN mensuales al terminar el periodo pagado.
                </label>
                <x-button type="submit" variant="primary">Programar reducción</x-button>
            </form>
        @elseif ($current->scheduled_package_id !== null)
            <p class="mt-3 text-sm text-slate-700">Ya tienes una reducción programada. Puedes gestionarla desde Mi suscripción.</p>
        @endif
    </x-card>
</div>
@endsection
