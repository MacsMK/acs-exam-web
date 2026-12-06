<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        NormalizesExamWindow.php
 * Ubicación:      app/Http/Requests/Concerns/NormalizesExamWindow.php
 * Requerimiento:  RF-EXA-017, RF-EXA-018, RNF-CON-001
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 24/11/2026
 * Descripción:    Trait que guarda la ventana de aplicación del examen
 *                 (apertura y cierre) en la hora de la aplicación, sin
 *                 desfase de zona horaria.
 * ============================================================================
 */

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Carbon;

trait NormalizesExamWindow
{
    protected function passedValidation(): void
    {
        $timezone = (string) config('app.timezone');

        // Las columnas de la ventana guardan la hora de la aplicación sin offset.
        foreach (['starts_at', 'ends_at'] as $attribute) {
            $submitted = $this->validator->getValue($attribute);
            if ($submitted !== null) {
                $date = Carbon::parse((string) $submitted, $timezone)->setTimezone($timezone);
                $this->validator->setValue($attribute, $date->toDateTimeString());
            }
        }
    }
}
