<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ExamConfigurationUpdateRequest.php
 * Ubicación:      app/Http/Requests/ExamConfigurationUpdateRequest.php
 * Requerimiento:  RF-EXA-009..019
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.3.0
 * Fecha Creación: 09/11/2026
 * Descripción:    Validación formal para la configuración de tiempos,
 *                 ponderaciones decimales exactas (100.00), ventana horaria,
 *                 escala inmutable con intentos y aislamiento multi-docente
 *                 en group_ids [CRÍTICA-01] (ADR-017, ADR-056).
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesExamWindowChanges;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

use App\Models\Exam;
use App\Models\Group;
use App\Models\Scopes\TenantTeacherScope;

class ExamConfigurationUpdateRequest extends FormRequest
{
    use ValidatesExamWindowChanges;

    protected function prepareForValidation(): void
    {
        if ($this->boolean('group_selection_submitted') && $this->missing('group_ids')) {
            $this->merge(['group_ids' => []]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || $user->role !== 'teacher') {
            return false;
        }

        $exam = $this->route('exam');
        if ($exam instanceof Exam) {
            return (int) $exam->teacher_id === (int) $user->id;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $teacherId = $this->user()?->id;

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'navigation_mode' => ['sometimes', 'required', 'in:sequential,free'],
            'free_duration_minutes' => ['nullable', 'required_if:navigation_mode,free', 'integer', 'min:1', 'max:2147483647'],
            'grading_scale' => ['required', 'in:0-10,0-100'],
            'result_visibility_mode' => [
                'required',
                'in:final_score,estimated_score,objective_only_pending,hidden',
            ],
            'max_allowed_incidents' => ['required', 'integer', 'min:0', 'max:' . Exam::MAX_ALLOWED_INCIDENTS],
            'randomize_question_order' => ['required', 'boolean'],
            'require_webcam' => ['sometimes', 'nullable', 'boolean'],
            'starts_at' => ['sometimes', 'bail', 'required', 'date'],
            'ends_at' => ['sometimes', 'bail', 'required', 'date'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('acs_groups', 'id')->where('teacher_id', $teacherId),
            ],
            'group_windows' => ['sometimes', 'array'],
            'group_windows.*' => ['array:starts_at,ends_at'],
            'group_windows.*.starts_at' => ['nullable', 'date'],
            'group_windows.*.ends_at' => ['nullable', 'date'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.points_weight' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'questions.*.time_limit_seconds' => ['required', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $exam = $this->route('exam');
            $teacherId = $this->user()?->id;

            // 1. Validar la suma en centésimas (100.00 ± 0.01).
            $questions = $this->input('questions');
            if (is_array($questions) && $questions !== []) {
                $totalCents = 0;
                $allNumeric = true;

                foreach ($questions as $item) {
                    if (! is_array($item) || ! isset($item['points_weight']) || ! is_numeric($item['points_weight'])) {
                        $allNumeric = false;
                        break;
                    }

                    $totalCents += (int) round((float) $item['points_weight'] * 100);
                }

                if ($allNumeric && abs($totalCents - 10000) > 1) {
                    $validator->errors()->add(
                        'questions',
                        'La suma de ponderaciones debe ser de 100.00 puntos, con una tolerancia de 0.01 puntos'
                    );
                }
            }

            if (! ($exam instanceof Exam)) {
                return;
            }

            // 2. Impedir cambio de escala si ya existen intentos registrados
            if ($exam->studentAttempts()->exists()
                && (is_scalar($this->input('grading_scale')) && (string) $this->input('grading_scale') !== (string) $exam->grading_scale)
            ) {
                $validator->errors()->add(
                    'grading_scale',
                    'No puedes cambiar la escala de calificación porque el examen ya tiene intentos registrados'
                );
            }

            // 3. Validar coherencia de ventana horaria (starts_at < ends_at)
            if (! $validator->errors()->hasAny(['starts_at', 'ends_at'])) {
                $effectiveStart = $this->submittedWindowDate($validator, 'starts_at') ?? $exam->starts_at;
                $effectiveEnd = $this->submittedWindowDate($validator, 'ends_at') ?? $exam->ends_at;

                if ($effectiveStart !== null && $effectiveEnd?->lte($effectiveStart)) {
                    $validator->errors()->add(
                        'ends_at',
                        'La fecha de cierre debe ser posterior a la fecha de inicio'
                    );
                }
            }

            if (! ($exam->is_published && ($exam->hasStartedWindow() || $exam->isWindowClosed()))) {
                $this->validateExamWindowChanges($validator, $exam);
            }

            // Programación propia de cada aplicación dentro de la común (RF-EXA-016, RF-EXA-017;
            // DE-03, acuerdo del 07/12/2026).
            $commonStart = $this->submittedWindowDate($validator, 'starts_at') ?? $exam->starts_at;
            $commonEnd = $this->submittedWindowDate($validator, 'ends_at') ?? $exam->ends_at;
            foreach ((array) $this->input('group_windows', []) as $groupKey => $window) {
                if (! is_array($window)) {
                    continue;
                }
                $start = filled($window['starts_at'] ?? null) && strtotime((string) $window['starts_at']) !== false
                    ? \Illuminate\Support\Carbon::parse((string) $window['starts_at']) : null;
                $end = filled($window['ends_at'] ?? null) && strtotime((string) $window['ends_at']) !== false
                    ? \Illuminate\Support\Carbon::parse((string) $window['ends_at']) : null;
                if ($start !== null && $end !== null && $end->lte($start)) {
                    $validator->errors()->add("group_windows.{$groupKey}.ends_at", 'La hora límite del grupo debe ser posterior a su apertura');
                }
                if ($start !== null && (($commonStart !== null && $start->lt($commonStart)) || ($commonEnd !== null && $start->gte($commonEnd)))) {
                    $validator->errors()->add("group_windows.{$groupKey}.starts_at", 'La apertura del grupo debe quedar dentro de la programación común del examen');
                }
                if ($end !== null && (($commonEnd !== null && $end->gt($commonEnd)) || ($commonStart !== null && $end->lte($commonStart)))) {
                    $validator->errors()->add("group_windows.{$groupKey}.ends_at", 'La hora límite del grupo debe quedar dentro de la programación común del examen');
                }
            }

            // 4. Validar que los grupos seleccionados estén abiertos o ya asignados al examen
            $submittedGroups = $this->input('group_ids');
            if ($teacherId !== null && is_array($submittedGroups) && $submittedGroups !== []) {
                $assignedIds = $exam->groups()->pluck('acs_groups.id')->map(static fn (mixed $id): int => (int) $id)->all();
                $numericIds = array_values(array_filter(array_map('intval', $submittedGroups), static fn (int $id): bool => $id > 0));

                $groups = Group::query()
                    ->withoutGlobalScope(TenantTeacherScope::class)
                    ->where('teacher_id', $teacherId)
                    ->whereIn('id', $numericIds)
                    ->get()
                    ->keyBy('id');

                foreach ($submittedGroups as $index => $rawGroupId) {
                    if (! is_numeric($rawGroupId)) {
                        continue;
                    }

                    $groupId = (int) $rawGroupId;
                    $group = $groups->get($groupId);

                    if ($group !== null && $group->is_closed && ! in_array($groupId, $assignedIds, true)) {
                        $validator->errors()->add(
                            "group_ids.{$index}",
                            'No puedes asignar un grupo cerrado que no pertenecía previamente al examen'
                        );
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'group_windows.*.array' => 'La programación del grupo no tiene un formato válido',
            'group_windows.*.starts_at.date' => 'La apertura del grupo no tiene un formato válido',
            'group_windows.*.ends_at.date' => 'La hora límite del grupo no tiene un formato válido',
            'title.required' => 'El campo título es obligatorio',
            'title.string' => 'El título debe ser una cadena de texto válida',
            'title.max' => 'El título no debe exceder los 150 caracteres',
            'grading_scale.required' => 'El campo escala de calificación es obligatorio',
            'grading_scale.in' => 'La opción seleccionada en escala de calificación no es válida',
            'result_visibility_mode.required' => 'El campo visibilidad de resultados es obligatorio',
            'result_visibility_mode.in' => 'La opción seleccionada en visibilidad de resultados no es válida',
            'max_allowed_incidents.required' => 'El campo incidentes permitidos es obligatorio',
            'max_allowed_incidents.integer' => 'El número de incidentes permitidos debe ser un entero',
            'max_allowed_incidents.min' => 'El número de incidentes permitidos debe ser mayor o igual que 0',
            'max_allowed_incidents.max' => 'El número de incidentes permitidos no debe exceder :max',
            'randomize_question_order.required' => 'El campo aleatorizar orden es obligatorio',
            'randomize_question_order.boolean' => 'El campo aleatorizar orden debe ser verdadero o falso',
            'require_webcam.boolean' => 'El campo cámara requerida debe ser verdadero o falso',
            'starts_at.required' => 'El campo fecha de inicio es obligatorio',
            'starts_at.date' => 'La fecha de inicio no tiene un formato válido',
            'ends_at.required' => 'El campo fecha de cierre es obligatorio',
            'ends_at.date' => 'La fecha de cierre no tiene un formato válido',
            'group_ids.array' => 'Los grupos seleccionados deben enviarse como un arreglo',
            'group_ids.*.integer' => 'El identificador de grupo debe ser un número entero',
            'group_ids.*.distinct' => 'No puedes asignar el mismo grupo más de una vez',
            'group_ids.*.exists' => 'Alguno de los grupos seleccionados no existe o no pertenece a tu catálogo docente',
            'questions.required' => 'El examen debe incluir al menos una pregunta para configurarse',
            'questions.array' => 'Las preguntas configuradas deben enviarse como un arreglo',
            'questions.min' => 'El examen debe incluir al menos una pregunta para configurarse',
            'questions.*.points_weight.required' => 'La ponderación por pregunta es obligatoria',
            'questions.*.points_weight.numeric' => 'La ponderación debe ser un valor numérico',
            'questions.*.points_weight.min' => 'La ponderación mínima por reactivo es de 0.01 puntos',
            'questions.*.points_weight.max' => 'La ponderación máxima por reactivo es de 100 puntos',
            'questions.*.time_limit_seconds.required' => 'El tiempo límite por pregunta es obligatorio',
            'questions.*.time_limit_seconds.integer' => 'El tiempo límite por pregunta debe ser un número entero',
            'questions.*.time_limit_seconds.min' => 'El tiempo asignado debe ser mayor que 0 segundos',
        ];
    }
}
