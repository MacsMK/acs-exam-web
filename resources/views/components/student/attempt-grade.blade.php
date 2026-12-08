{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Componente: x-student.attempt-grade (MPW-V3 §7.3, RF-REP-003) --}}
@props(['grade'])

<span {{ $attributes->class(['inline-flex flex-wrap items-center justify-center gap-2']) }}>
    @if ($grade['score'] !== null)
        <span class="whitespace-nowrap font-mono text-sm font-semibold text-acode-primary">
            {{ number_format($grade['score'], (int) $grade['scaleMax'] === 100 ? 0 : 2) }} / {{ $grade['scaleMax'] }}
        </span>
    @endif

    <x-badge :variant="$grade['variant']" :class="$grade['variant'] === 'danger' ? '!text-acode-danger-dark' : ''">
        {{ $grade['label'] }}
    </x-badge>
</span>
