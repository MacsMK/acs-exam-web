{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/group-occupancy.blade.php (MPW-V3 §§6.9, 7.3, 8, RF-SUS-007..010, RF-GRU-014) --}}
{{-- Cupo por grupo activo en «Mi suscripción»: inscritos y lugares disponibles. --}}
<section aria-labelledby="group-occupancy-title" class="space-y-2 border-t border-slate-200 pt-4">
    <h3 id="group-occupancy-title" class="text-base font-semibold text-acode-primary">Alumnos inscritos por grupo</h3>
    @if ($groupOccupancy->isEmpty())
        <p class="text-sm text-slate-700">Puedes inscribir hasta {{ $studentsPerGroup }} alumnos en cada grupo activo.</p>
    @else
        @php($busiest = $groupOccupancy->first())
        <p class="text-sm text-slate-700">
            Tu grupo más ocupado es <strong>{{ $busiest->name }}</strong>,
            con {{ $busiest->students_count }} de {{ $studentsPerGroup }} inscritos.
            @if ($busiest->students_count > $studentsPerGroup)
                Excede el cupo por {{ $busiest->students_count - $studentsPerGroup }}.
            @else
                Lugares disponibles: {{ $studentsPerGroup - $busiest->students_count }}.
            @endif
        </p>
        <details class="group">
            <summary class="cursor-pointer text-sm font-semibold text-acode-tech">Ver cupo por grupo</summary>
            <ul class="mt-2 divide-y divide-slate-200" role="list">
                @foreach ($groupOccupancy as $group)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2 text-sm">
                        <a href="{{ route('groups.show', $group) }}" class="break-words text-acode-tech underline">{{ $group->name }}</a>
                        <span class="tabular-nums text-slate-700">
                            {{ $group->students_count }} de {{ $studentsPerGroup }} inscritos ·
                            @if ($group->students_count > $studentsPerGroup)
                                {{ $group->students_count - $studentsPerGroup }} sobre el cupo
                            @else
                                {{ $studentsPerGroup - $group->students_count }} disponibles
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
