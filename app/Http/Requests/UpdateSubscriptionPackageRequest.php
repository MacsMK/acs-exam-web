<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        UpdateSubscriptionPackageRequest.php
 * Ubicación:      app/Http/Requests/UpdateSubscriptionPackageRequest.php
 * Requerimiento:  RF-ADM-008, RF-ADM-009
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.1
 * Fecha Creación: 07/12/2026
 * Descripción:    Valida el precio mensual y las capacidades de un paquete
 *                 docente. Un campo de capacidad vacío significa ilimitado,
 *                 excepto el cupo de alumnos por grupo, que es obligatorio.
 * ============================================================================
 */

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSubscriptionPackageRequest extends FormRequest
{
    /**
     * Solo el superadministrador modifica los paquetes.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    /**
     * Reglas del precio y las capacidades.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $capacity = ['nullable', 'integer', 'min:1', 'max:1000000'];

        return [
            'monthly_price' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:99999.99'],
            'max_groups' => $capacity,
            'max_questions' => $capacity,
            'max_concurrent_students' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_active_exams' => $capacity,
            'ai_requests_limit' => $capacity,
        ];
    }

    /**
     * Mensajes de validación en español (MPW-V3 §8.11).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monthly_price.required' => 'El campo precio mensual es obligatorio',
            'monthly_price.numeric' => 'El precio mensual no tiene un formato válido',
            'monthly_price.decimal' => 'El precio mensual debe tener como máximo dos decimales',
            'monthly_price.min' => 'El precio mensual debe ser mayor o igual que 1',
            'monthly_price.max' => 'El precio mensual debe ser menor o igual que 99999.99',
            'max_concurrent_students.required' => 'El campo alumnos por grupo es obligatorio',
            '*.integer' => ':Articulo :attribute debe ser un número entero',
            '*.min' => ':Articulo :attribute debe ser mayor o igual que 1',
            '*.max' => ':Articulo :attribute debe ser menor o igual que :max',
        ];
    }

    /**
     * Nombres de los campos en los mensajes.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'max_groups' => 'grupos activos',
            'max_questions' => 'reactivos en banco',
            'max_concurrent_students' => 'alumnos por grupo',
            'max_active_exams' => 'exámenes con cupo reservado',
            'ai_requests_limit' => 'créditos de IA por ciclo',
        ];
    }
}
