<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        GroupStoreRequest.php
 * Ubicación:      app/Http/Requests/GroupStoreRequest.php
 * Requerimiento:  RF-GRU-001, RF-GRU-021, RNF-CON-003
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.2.0
 * Fecha Creación: 26/10/2026
 * Descripción:    FormRequest de alta de grupo. Solo el docente dueño lo crea
 *                 (ADR-017).
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Models\Group;
use App\Support\GradebookCatalogContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Alta de grupo (RW-32 a RW-36). Solo el docente dueño lo crea.
 */
class GroupStoreRequest extends FormRequest
{
    public const FIELD_RULES = [
        'name' => ['required', 'string', 'max:120'],
        'subject' => ['nullable', 'string', 'max:120'],
        'description' => ['nullable', 'string', 'max:500'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->role === 'teacher';
    }

    protected function getRedirectUrl(): string
    {
        $catalogContext = GradebookCatalogContext::destinationQuery($this);

        return $catalogContext !== []
            ? route('groups.create', $catalogContext)
            : parent::getRedirectUrl();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fieldRulesFor(?int $teacherId, ?int $ignoreGroupId = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:120',
                function (string $attribute, mixed $value, Closure $fail) use ($teacherId, $ignoreGroupId): void {
                    if ($teacherId === null || ! is_string($value)) {
                        return;
                    }

                    $normalized = mb_strtolower(trim($value));

                    $exists = Group::query()
                        ->where('teacher_id', $teacherId)
                        ->when($ignoreGroupId !== null, fn ($query) => $query->whereKeyNot($ignoreGroupId))
                        ->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])
                        ->exists();

                    if ($exists) {
                        $fail('Ya existe un grupo registrado con ese nombre');
                    }
                },
            ],
            'subject' => self::FIELD_RULES['subject'],
            'description' => self::FIELD_RULES['description'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::fieldRulesFor($this->user()?->id, $this->replayedGroupId()) + [
            'creation_key' => ['sometimes', 'required', 'uuid'],
            'prepare_new_form' => ['sometimes', 'accepted'],
        ];
    }

    public function creationKey(): string
    {
        // Formularios anteriores al despliegue solo identifican la sesión y su captura.
        $intent = $this->validated('creation_key') ?? serialize([
            $this->session()->getId(),
            $this->validated('name'),
            $this->validated('subject'),
            $this->validated('description'),
        ]);

        return hash('sha256', $intent);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El campo nombre del grupo es obligatorio',
            'name.max' => 'El nombre del grupo no debe exceder los 120 caracteres',
            'subject.max' => 'La materia no debe exceder los 120 caracteres',
            'description.max' => 'La descripción no debe exceder los 500 caracteres',
        ];
    }

    /**
     * Grupo ya creado por este mismo formulario: el reenvío lo recupera en lugar de chocar con su propio nombre.
     *
     * @return int|null Identificador del grupo con la misma clave de alta.
     */
    private function replayedGroupId(): ?int
    {
        $key = $this->input('creation_key');
        $teacherId = $this->user()?->id;

        if ($teacherId === null || ! is_string($key) || ! Str::isUuid($key)) {
            return null;
        }

        $groupId = Group::query()
            ->where('teacher_id', $teacherId)
            ->where('creation_key', hash('sha256', $key))
            ->value('id');

        return $groupId === null ? null : (int) $groupId;
    }
}
