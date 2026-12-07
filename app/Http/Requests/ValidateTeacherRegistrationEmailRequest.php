<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Valida el correo antes de la acreditación docente (MPW-V3 §8.10.6 y Tabla 18). */
class ValidateTeacherRegistrationEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['email' => RegisterTeacherRequest::EMAIL_RULES];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return RegisterTeacherRequest::EMAIL_MESSAGES;
    }
}
