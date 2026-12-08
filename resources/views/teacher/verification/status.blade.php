{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/verification/status.blade.php (MPW-V3 §4.1.2, §7.3, §7.8.2, §8.5, §8.6, Tabla 10, Tabla 18) --}}
@extends('layouts.app')

@section('title', 'Verificación de cuenta docente')

@section('content')
<div class="space-y-6">
    {{-- Encabezado principal --}}
    <x-page-header
        title="Verificación de cuenta docente"
        subtitle="Consulta el estado de tu acreditación docente o canjea un código institucional."
    >
        <x-slot:badge>
            @if ($user->isPendingTeacherVerification())
                <x-badge variant="warning">En revisión</x-badge>
            @elseif ($user->isRejectedTeacherVerification())
                <x-badge variant="danger">Acción requerida</x-badge>
            @else
                <x-badge variant="success">Cuenta verificada</x-badge>
            @endif
        </x-slot:badge>
    </x-page-header>

    {{-- Indicador de progreso de 3 pasos --}}
    <x-card padding="p-5">
        <ol class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Progreso de verificación docente">
            {{-- Paso 1: Registro y 2FA completados --}}
            <li class="flex items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-acode-accent text-white shadow-sm">
                    <x-icon name="check" class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-acode-accent">Paso 1 · Completado</p>
                    <p class="text-sm font-semibold text-acode-primary">Registro y 2FA completados</p>
                </div>
            </li>

            {{-- Paso 2: Validación docente --}}
            <li class="flex items-center gap-3">
                @if ($user->isVerifiedTeacher())
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-acode-accent text-white shadow-sm">
                        <x-icon name="check" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-acode-accent">Paso 2 · Completado</p>
                        <p class="text-sm font-semibold text-acode-primary">Validación docente</p>
                    </div>
                @elseif ($user->isRejectedTeacherVerification())
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-acode-danger text-white shadow-sm">
                        <x-icon name="warning" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-acode-danger">Paso 2 · Requiere corrección</p>
                        <p class="text-sm font-semibold text-acode-primary">Validación docente</p>
                    </div>
                @else
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-acode-tech text-white font-bold text-sm shadow-sm">
                        2
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-acode-tech">Paso 2 · En curso</p>
                        <p class="text-sm font-semibold text-acode-primary">Validación docente</p>
                    </div>
                @endif
            </li>

            {{-- Paso 3: Elección de plan o prueba --}}
            <li class="flex items-center gap-3">
                @if ($user->isVerifiedTeacher() && ! $user->needsPlanOnboarding())
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-acode-accent text-white shadow-sm">
                        <x-icon name="check" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-acode-accent">Paso 3 · Habilitado</p>
                        <p class="text-sm font-semibold text-acode-primary">Elección de plan o prueba</p>
                    </div>
                @else
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-200 text-slate-500 font-bold text-sm">
                        3
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Paso 3 · Pendiente</p>
                        <p class="text-sm font-medium text-slate-500">Elegir plan o prueba gratuita</p>
                    </div>
                @endif
            </li>
        </ol>
    </x-card>

    {{-- Estado 1: Solicitud pendiente de revisión --}}
    @if ($user->isPendingTeacherVerification())
        <x-card>
            <x-slot:title>Solicitud recibida y en revisión</x-slot:title>
            <x-slot:subtitle>Nuestro equipo administrativo revisará tu comprobante docente en breve</x-slot:subtitle>

            <div class="space-y-5">
                <div class="rounded-xl border border-acode-warning/40 bg-acode-warning/15 p-4 flex items-start gap-3">
                    <x-icon name="clock" class="h-5 w-5 text-acode-warning-dark shrink-0 mt-0.5" />
                    <div class="text-sm text-acode-primary space-y-1">
                        <p class="text-xs text-slate-700 leading-relaxed">
                            Recibirás el resultado de la revisión en <span class="font-semibold text-acode-primary">{{ $user->email }}</span>.
                            Si tu acreditación se aprueba, podrás elegir la prueba gratuita o contratar un plan al ingresar al panel.
                        </p>
                    </div>
                </div>

                {{-- Resumen de datos declarados --}}
                <div>
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Datos declarados en tu solicitud</h4>
                    <x-summary-list>
                        <x-summary-item label="Institución educativa" :value="$verification?->institution_name ?: 'No especificada'" compact />

                        @if ($verification?->educational_level)
                            <x-summary-item label="Nivel educativo" :value="$verification->educationalLevelLabel()" compact />
                        @endif

                        <x-summary-item label="Acreditación adjunta" :value="$verification?->credentialTypeLabel() ?? 'Comprobante de adscripción docente'" compact />
                        <x-summary-item label="Cédula profesional SEP" compact>
                            <x-slot:valueSlot><span class="font-mono">{{ $verification?->professional_license ?: 'No proporcionada' }}</span></x-slot:valueSlot>
                        </x-summary-item>
                        <x-summary-item label="Fecha y hora de envío" :value="$verification?->submitted_at?->format('d/m/Y H:i') ?? 'Reciente'" compact />
                        <x-summary-item label="Resguardo documental" compact>
                            <x-slot:valueSlot>
                                @if ($verification?->hasDocument())
                                    Comprobante en revisión privada
                                @elseif ($verification?->document_purged_at)
                                    Comprobante eliminado tras revisión
                                @else
                                    En proceso de validación
                                @endif
                            </x-slot:valueSlot>
                        </x-summary-item>
                    </x-summary-list>
                </div>

                {{-- Aviso LFPDPPP sobre purga automática --}}
                <div class="rounded-xl border border-acode-tech/25 bg-acode-surface/60 p-4 flex items-start gap-3">
                    <x-icon name="shield" class="h-5 w-5 text-acode-tech shrink-0 mt-0.5" />
                    <p class="text-xs text-slate-700 leading-relaxed">
                        <span class="font-semibold text-acode-primary">Protección de datos personales (LFPDPPP):</span>
                        Tu comprobante permanece en almacenamiento privado de acceso restringido únicamente durante la dictaminación y se elimina de manera automática e irreversible al finalizar la revisión.
                    </p>
                </div>
            </div>
        </x-card>

    {{-- Estado 2: Solicitud rechazada — corrección y reenvío --}}
    @elseif ($user->isRejectedTeacherVerification())
        {{-- Alerta con motivo de rechazo --}}
        <div class="rounded-xl border border-acode-danger/30 bg-acode-danger/10 p-5 text-acode-danger shadow-sm" role="alert">
            <div class="flex items-start gap-3">
                <x-icon name="warning" class="h-5 w-5 shrink-0 mt-0.5" />
                <div class="space-y-1.5">
                    <h2 class="text-sm font-bold">Tu solicitud de verificación fue rechazada</h2>
                    <p class="text-xs text-slate-700">Motivo registrado por el equipo administrativo:</p>
                    <p class="rounded-lg bg-white/80 border border-acode-danger/20 px-3.5 py-2.5 text-sm font-medium text-acode-ink">
                        {{ $verification?->rejection_reason ?: 'El comprobante proporcionado no pudo ser validado. Por favor corrige tus datos y adjunta un documento legible.' }}
                    </p>
                    <p class="text-xs text-slate-600 pt-1">
                        Tu archivo anterior fue eliminado automáticamente por seguridad (LFPDPPP). Puedes corregir la información y enviar un nuevo comprobante a continuación.
                    </p>
                </div>
            </div>
        </div>

        {{-- Formulario de reenvío documental --}}
        <x-card>
            <x-slot:title>Corregir datos y reenviar comprobante</x-slot:title>
            <x-slot:subtitle>Asegúrate de adjuntar un documento claro, vigente y legible en formato PDF, JPG o PNG (máx. 5 MB)</x-slot:subtitle>

            <form
                method="POST"
                action="{{ route('teacher.verification.resubmit') }}"
                enctype="multipart/form-data"
                id="resubmit-verification-form"
                class="space-y-4"
                x-data="teacherEvidenceFields()"
                x-on:submit="startSubmission($event, true)"
                x-on:pageshow.window="resetSubmission()"
             data-validation-es>
                @csrf

                <x-form.teacher-evidence
                    :institution="$verification?->institution_name"
                    document-label="Nuevo comprobante docente (credencial, constancia u horario)"
                    document-prompt="Haz clic para seleccionar el nuevo comprobante"
                    document-help="Formatos PDF, JPG o PNG (máx. 5 MB). Se resguarda en almacenamiento privado y se elimina automáticamente al concluir la revisión."
                    required
                />

                <div x-data="{ showLicense: {{ old('professional_license', $verification?->professional_license) ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="showLicense = !showLicense"
                        class="text-xs font-medium text-slate-500 hover:text-acode-tech transition"
                        x-text="showLicense ? '− Ocultar cédula profesional SEP' : '+ Agregar o corregir cédula profesional SEP (opcional)'"
                    ></button>

                    <div x-show="showLicense" x-cloak x-transition.opacity.duration.150ms class="mt-2">
                        <x-form.group name="professional_license" label="Cédula profesional SEP (opcional)">
                            <x-form.input
                                type="text"
                                name="professional_license"
                                value="{{ old('professional_license', $verification?->professional_license) }}"
                                maxlength="8"
                                pattern="[0-9]{7,8}"
                                inputmode="numeric"
                                placeholder="7 u 8 dígitos (opcional)"
                            />
                        </x-form.group>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <x-button
                        type="submit"
                        variant="primary"
                        size="md"
                        loading-when="submitting"
                        x-bind:disabled="submitting || documentError !== ''"
                    >
                        <span aria-live="polite" x-text="submitLabel">Enviar solicitud</span>
                    </x-button>
                </div>
            </form>
        </x-card>

    {{-- Estado 3: Cuenta ya verificada --}}
    @else
        <x-card>
            <x-slot:title>Identidad docente verificada</x-slot:title>
            <x-slot:subtitle>En el panel podrás consultar tu plan o elegir una opción si aún está pendiente</x-slot:subtitle>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <p class="text-sm text-slate-600">
                    Ya puedes administrar tus grupos, banco de preguntas, exámenes y calificaciones desde tu panel docente.
                </p>
                <x-button :href="route('dashboard')" variant="primary" size="md" class="shrink-0">
                    Abrir panel docente
                </x-button>
            </div>
        </x-card>
    @endif

    {{-- Tarjeta secundaria de canje inmediato de código institucional (para pending o rejected) --}}
    @if ($user->isPendingTeacherVerification() || $user->isRejectedTeacherVerification())
        <x-card class="border-acode-accent/35">
            <x-slot:title>¿Ya cuentas con un código de invitación institucional?</x-slot:title>
            <x-slot:subtitle>Si tu institución o coordinación te entregó un código vigente, canjéalo para completar la acreditación y elegir un plan</x-slot:subtitle>

            <form
                method="POST"
                action="{{ route('teacher.verification.redeem-code') }}"
                id="redeem-code-form"
                class="flex flex-col gap-3 sm:flex-row sm:items-end"
             data-validation-es>
                @csrf

                <x-form.group name="invitation_code" label="Código de invitación institucional" required class="flex-1">
                    <x-form.input
                        type="text"
                        name="invitation_code"
                        maxlength="32"
                        value="{{ old('invitation_code') }}"
                        prefixIcon="key"
                        placeholder="Ej. INST-XXXX-XXXX"
                        class="uppercase font-mono tracking-wider"
                        required
                    />
                </x-form.group>

                <x-button type="submit" variant="accent" size="md" class="w-full sm:w-auto shrink-0">
                    Continuar
                </x-button>
            </form>
        </x-card>
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/character-filter.js') }}"></script>
<script>
    (function () {
        const licenseField = document.querySelector('#resubmit-verification-form [name="professional_license"]');
        if (licenseField) {
            licenseField.addEventListener('input', function () {
                const cleaned = licenseField.value.replace(/[^0-9]/g, '');
                if (cleaned !== licenseField.value) {
                    licenseField.value = cleaned;
                }
            });
        }

        const codeField = document.querySelector('#redeem-code-form [name="invitation_code"]');
        if (codeField) {
            codeField.addEventListener('input', function () {
                const normalized = codeField.value.replace(/\s+/g, '').toUpperCase();
                if (normalized !== codeField.value) {
                    codeField.value = normalized;
                }
            });
        }
    })();
</script>
@endpush
