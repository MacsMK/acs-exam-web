{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: exams/partials/_monitor-empty.blade.php (MPW-V3 §7.6, RF-REP-016) --}}
@if ($withoutStudents)
    <x-empty-state icon="userGroup" title="Sin estudiantes registrados"
                   message="Aún no hay estudiantes matriculados en los grupos asignados al examen." />
@else
    <x-empty-state icon="search" title="No se encontraron estudiantes"
                   message="Ningún estudiante coincide con la búsqueda y el estado seleccionados." />
@endif
