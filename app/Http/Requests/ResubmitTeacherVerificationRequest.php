<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ResubmitTeacherVerificationRequest.php
 * Ubicación:      app/Http/Requests/ResubmitTeacherVerificationRequest.php
 * Requerimiento:  RF-AUT-001, ADR-057 (Reenvío de Acreditación Docente)
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 18/11/2026
 * Descripción:    Valida el reenvío de comprobante documental de un docente
 *                 cuya solicitud de verificación fue previamente rechazada.
 * ============================================================================
 */

namespace App\Http\Requests;

/**
 * Form Request para el reenvío de comprobante docente tras un rechazo.
 *
 * @package App\Http\Requests
 */
class ResubmitTeacherVerificationRequest extends TeacherEvidenceRequest
{
    /**
     * Autoriza exclusivamente a docentes con solicitud de acreditación rechazada.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === 'teacher'
            && $user->isRejectedTeacherVerification();
    }

    /**
     * Reglas de validación del nuevo comprobante y metadatos institucionales.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->evidenceRules('required');
    }
}
