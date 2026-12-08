{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/_plan-fit.blade.php (MPW-V3 §7.3, §8.5, RF-SUS-007..010, ADR-071) --}}
{{-- Excedentes de la cuenta frente al plan elegido, con enlaces al grupo, reactivo o examen que requiere ajuste. --}}
@if (! $fit['compatible'])
    <div class="space-y-3" aria-label="Excedentes de la cuenta">
        <h2 class="font-semibold text-acode-primary">Ajustes necesarios</h2>
        <ul class="list-disc space-y-2 pl-5 text-sm text-slate-700">
            @foreach ($fit['issues'] as $issue)
                <li><a class="text-acode-tech underline" href="{{ $issue['url'] }}">{{ $issue['message'] }}</a></li>
            @endforeach
        </ul>
        @if ($fit['suggestions'])
            <details class="rounded-lg border border-slate-200 p-3">
                <summary class="cursor-pointer font-semibold text-acode-primary">Ver ajustes sugeridos</summary>
                <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-slate-700">
                    @foreach ($fit['suggestions'] as $suggestion)
                        <li><a class="text-acode-tech underline" href="{{ $suggestion['url'] }}">{{ $suggestion['message'] }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endif
        <p class="text-sm text-slate-700">Revisa los efectos antes de actuar. Retirar a un alumno revoca su acceso al grupo y requiere que termine cualquier intento en curso. Al cerrar un grupo comienza su plazo de conservación de 12 meses, con aviso 30 días antes de la eliminación de sus datos académicos.</p>
        <a class="text-sm font-semibold text-acode-tech underline" href="{{ url()->current() }}">Volver a comprobar los cupos</a>
    </div>
@endif
