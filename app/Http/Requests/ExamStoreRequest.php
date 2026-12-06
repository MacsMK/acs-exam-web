<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ExamStoreRequest.php
 * Ubicación:      app/Http/Requests/ExamStoreRequest.php
 * Requerimiento:  RF-EXA-006, RF-EXA-011, RF-EXA-017, RF-EXA-018
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.1.0
 * Fecha Creación: 26/10/2026
 * Descripción:    FormRequest de alta de examen (datos base): título, escala
 *                 de calificación, visibilidad del resultado, incidentes
 *                 máximos, ventana de aplicación y grupos abiertos del
 *                 docente (ADR-017).
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesExamWindow;
use App\Models\Exam;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos base de un examen (RW-19, RW-20, RW-21, RW-25, RW-26, RW-27).
 */
class ExamStoreRequest extends FormRequest
{
    use NormalizesExamWindow;

    public function authorize(): bool
    {
        return $this->user()?->role === 'teacher';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $now = now(config('app.timezone'));
        $currentMinute = $now->copy()->startOfMinute()->toIso8601String();
        $nextSecond = $now->copy()->addSecond()->toIso8601String();

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'grading_scale' => ['required', 'in:0-10,0-100'],
            'randomize_question_order' => ['sometimes', 'boolean'],
            'result_visibility_mode' => ['required', 'in:final_score,estimated_score,objective_only_pending,hidden'],
            'require_webcam' => ['nullable', 'boolean'],
            'max_allowed_incidents' => ['required', 'integer', 'min:0', 'max:' . Exam::MAX_ALLOWED_INCIDENTS],
            'starts_at' => ['bail', 'required', 'date', 'after_or_equal:' . $currentMinute],
            'ends_at' => ['bail', 'required', 'date', 'after:starts_at', 'after_or_equal:' . $nextSecond],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('acs_groups', 'id')
                    ->where('teacher_id', $this->user()?->id)
                    ->where('is_closed', false),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El campo título es obligatorio',
            'title.string' => 'El título debe ser una cadena de texto válida',
            'title.max' => 'El título no debe exceder los 150 caracteres',
            'description.string' => 'La descripción debe ser una cadena de texto válida',
            'grading_scale.required' => 'El campo escala de calificación es obligatorio',
            'grading_scale.in' => 'La opción seleccionada en escala de calificación no es válida',
            'randomize_question_order.boolean' => 'El campo aleatorizar orden debe ser verdadero o falso',
            'result_visibility_mode.required' => 'El campo visibilidad del resultado es obligatorio',
            'result_visibility_mode.in' => 'La opción seleccionada en visibilidad del resultado no es válida',
            'require_webcam.boolean' => 'El campo cámara requerida debe ser verdadero o falso',
            'max_allowed_incidents.required' => 'El campo incidentes máximos permitidos es obligatorio',
            'max_allowed_incidents.integer' => 'El número de incidentes máximos permitidos debe ser un entero',
            'max_allowed_incidents.min' => 'El número de incidentes máximos permitidos debe ser mayor o igual que 0',
            'max_allowed_incidents.max' => 'El número de incidentes permitidos no debe exceder :max',
            'starts_at.required' => 'El campo fecha de inicio es obligatorio',
            'starts_at.date' => 'La fecha de inicio no tiene un formato válido',
            'starts_at.after_or_equal' => 'La fecha de inicio debe ser igual o posterior al minuto actual',
            'ends_at.required' => 'El campo fecha de cierre es obligatorio',
            'ends_at.date' => 'La fecha de cierre no tiene un formato válido',
            'ends_at.after' => 'La fecha de cierre debe ser posterior a la fecha de inicio',
            'ends_at.after_or_equal' => 'La fecha de cierre debe ser posterior a la hora actual',
            'group_ids.array' => 'Los grupos seleccionados deben enviarse como un arreglo',
            'group_ids.*.integer' => 'El identificador de grupo debe ser un número entero',
            'group_ids.*.distinct' => 'No puedes asignar el mismo grupo más de una vez',
            'group_ids.*.exists' => 'La opción seleccionada en grupo no es válida, está cerrada o no pertenece al docente',
        ];
    }
}
