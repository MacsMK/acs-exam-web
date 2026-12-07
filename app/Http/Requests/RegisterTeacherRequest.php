<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        RegisterTeacherRequest.php
 * Ubicación:      app/Http/Requests/RegisterTeacherRequest.php
 * Requerimiento:  RF-AUT-001, RF-AUT-011, ADR-057
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        2.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Valida el alta de una cuenta docente con acreditación
 *                 híbrida obligatoria: canje de código institucional vigente
 *                 o carga de comprobante documental privado (PDF/JPG/PNG <= 5
 *                 MB) junto con institución educativa y cédula profesional
 *                 SEP opcional.
 * ============================================================================
 */

namespace App\Http\Requests;

use App\Models\TeacherInvitationCode;
use App\Rules\ExactEmailDomain;
use Illuminate\Validation\Validator;

/**
 * Form Request de registro de docente con acreditación híbrida (MPW-V3 Tablas 7 y 18).
 *
 * @package App\Http\Requests
 */
class RegisterTeacherRequest extends TeacherEvidenceRequest
{
    public const EMAIL_RULES = ['bail', 'required', 'string', 'max:255', 'email:rfc,'.ExactEmailDomain::class];

    public const EMAIL_MESSAGES = [
        'email.required' => 'El campo correo electrónico es obligatorio',
        'email.string' => 'El correo electrónico no tiene un formato válido',
        'email.email' => 'El correo electrónico no tiene un formato válido',
        'email.max' => 'El correo electrónico no debe exceder los 255 caracteres',
    ];

    /**
     * Autoriza la petición pública de registro docente.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación para identidad personal y acreditación docente híbrida.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100', 'regex:/\A(?=.*\p{L})[\p{L}\p{M} ]+\z/u'],
            'last_name' => ['required', 'string', 'max:100', 'regex:/\A(?=.*\p{L})[\p{L}\p{M} ]+\z/u'],
            'email' => [...self::EMAIL_RULES, 'unique:acs_users,email'],
            'phone' => ['required', 'regex:/^[0-9]{10}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'accepts_privacy_notice' => ['accepted'],
            'invitation_code' => ['nullable', 'string', 'max:32'],
            ...$this->evidenceRules('required_without:invitation_code', 'nullable'),
        ];
    }

    /**
     * Mensajes de validación normalizados conforme a MPW-V3 §8.11 / Tabla 18.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'El campo nombre es obligatorio',
            'first_name.string' => 'El nombre no tiene un formato válido',
            'first_name.max' => 'El nombre no debe exceder los 100 caracteres',
            'first_name.regex' => 'El nombre no tiene un formato válido',

            'last_name.required' => 'El campo apellidos es obligatorio',
            'last_name.string' => 'El campo apellidos no tiene un formato válido',
            'last_name.max' => 'El campo apellidos no debe exceder los 100 caracteres',
            'last_name.regex' => 'El campo apellidos no tiene un formato válido',

            ...self::EMAIL_MESSAGES,
            'email.unique' => 'Este correo electrónico ya está registrado',

            'phone.required' => 'El campo teléfono es obligatorio',
            'phone.regex' => 'El teléfono debe contener 10 dígitos',

            'password.required' => 'El campo contraseña es obligatorio',
            'password.string' => 'El campo contraseña no tiene un formato válido',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres',
            'password.confirmed' => 'Los campos contraseña y confirmar contraseña deben coincidir',

            'accepts_privacy_notice.accepted' => 'Debes aceptar el aviso de privacidad para continuar',

            'invitation_code.string' => 'El código de invitación no tiene un formato válido',
            'invitation_code.max' => 'El código de invitación no debe exceder los 32 caracteres',

            ...parent::messages(),
        ];
    }

    /**
     * Valida la vigencia y cupo del código institucional cuando el docente lo
     * proporciona y el resto del formulario pasó sin errores (previene oráculo).
     *
     * @param Validator $validator Instancia del validador en curso.
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rawCode = $this->input('invitation_code');
            if (! is_string($rawCode) || trim($rawCode) === '') {
                return;
            }

            $normalized = TeacherInvitationCode::normalizeCode($rawCode);
            $code = TeacherInvitationCode::where('code', $normalized)->first();

            if ($code === null || ! $code->isUsable()) {
                $validator->errors()->add(
                    'invitation_code',
                    'El código de invitación no es válido, expiró o alcanzó su límite de usos',
                );
            }
        });
    }

    /**
     * Normaliza campos de acreditación docente antes de ejecutar las reglas.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $code = $this->input('invitation_code');
        if (is_string($code)) {
            $normalized = TeacherInvitationCode::normalizeCode($code);
            $this->merge(['invitation_code' => $normalized === '' ? null : $normalized]);
        }
    }
}
