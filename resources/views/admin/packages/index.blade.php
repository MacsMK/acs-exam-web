{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: admin/packages/index.blade.php (MPW-V3 §4.1.2, RF-ADM-008, RF-ADM-009) --}}
@extends('layouts.app')
@section('title', 'Paquetes docentes')
@section('content')
    <x-section-header
        title="Paquetes docentes"
        subtitle="El precio nuevo aplica a contrataciones nuevas y a la siguiente renovación. Las capacidades aplican de inmediato; lo que ya exceda un límite se conserva, pero no se puede crear más. Deja vacío un límite para que sea ilimitado."
    />
    <div class="grid gap-5 lg:grid-cols-3">
        @foreach ($packages as $package)
            <x-card>
                <h2 class="text-base font-semibold text-acode-primary">{{ $package->name }}</h2>
                <form method="post" action="{{ route('admin.packages.update', $package) }}" class="mt-3 grid gap-3" data-validation-es
                      x-data @submit.prevent="
                        const form = $el;
                        const message = 'Se actualizarán el precio y las capacidades del paquete {{ $package->name }}.';
                        if (window.AcodeAlert) {
                            window.AcodeAlert.confirm({ title: '¿Guardar cambios del paquete?', text: message, confirmButtonText: 'Guardar cambios', onConfirm: () => form.submit() });
                        } else if (window.confirm(message)) {
                            form.submit();
                        }
                      ">
                    @csrf
                    @method('PUT')
                    @foreach ([
                        'monthly_price' => ['Precio mensual (MXN)', '0.01', true],
                        'max_groups' => ['Grupos activos', '1', false],
                        'max_questions' => ['Reactivos en banco', '1', false],
                        'max_concurrent_students' => ['Alumnos por grupo', '1', true],
                        'max_active_exams' => ['Exámenes con cupo reservado', '1', false],
                        'ai_requests_limit' => ['Créditos de IA por ciclo', '1', false],
                    ] as $field => [$label, $step, $required])
                        <x-form.group :name="$field" :field-id="$field . '-' . $package->id" :label="$label" :required="$required">
                            <x-form.input :id="$field . '-' . $package->id" :name="$field" type="number" min="1" :step="$step"
                                          :value="old($field, $package->{$field})" :required="$required" />
                        </x-form.group>
                    @endforeach
                    <x-button type="submit" variant="primary" size="md">Guardar cambios</x-button>
                </form>
            </x-card>
        @endforeach
    </div>
@endsection
