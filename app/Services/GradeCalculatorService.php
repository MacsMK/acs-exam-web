<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        GradeCalculatorService.php
 * Ubicación:      app/Services/GradeCalculatorService.php
 * Requerimiento:  RF-CAL-011, RF-CAL-014, RF-CAL-017, RF-CAL-020, RF-EVA-011
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.1
 * Fecha Creación: 26/10/2026
 * Descripción:    Aplica la fórmula matemática de un periodo de evaluación
 *                 (acs_evaluation_periods.formula) y normaliza la
 *                 calificación de un examen base-100 hacia escala 0-10 u
 *                 0-100 (ADR-056).
 * ============================================================================
 */

namespace App\Services;

use App\Models\Exam;

class GradeCalculatorService
{
    /**
     * @param array<string, float|null> $components claves: exams, homework, project, other
     */
    public function calculate(string $formula, array $components): float
    {
        $total = '0';

        foreach (explode('+', str_replace(' ', '', $formula)) as $term) {
            if ($term === '') {
                continue;
            }

            [$component, $weight] = array_pad(explode('*', $term), 2, '1');
            $value = (string) ($components[$component] ?? 0);

            $total = bcadd($total, bcmul($value, $weight, 6), 6);
        }

        return (float) round((float) $total, 2);
    }

    /**
     * Convierte la fracción de puntos obtenidos a la escala del examen.
     * Los pesos históricos fuera de la tolerancia de publicación conservan la conversión de ADR-056.
     * La escala 0-100 es sin decimales (RF-CAL-010; DE-03 ACU-009): se redondea al entero más
     * cercano, con las mitades hacia arriba.
     */
    public function normalizeScoreForExam(float $rawPointsEarned, Exam $exam, float $totalExamWeight): float
    {
        $score = $this->normalizeExamFraction($rawPointsEarned, $exam, $totalExamWeight);

        return $exam->grading_scale === '0-100' ? round($score, 0, PHP_ROUND_HALF_UP) : $score;
    }

    /**
     * Calcula la calificación del examen en su escala antes del redondeo de la escala 0-100.
     *
     * @param float $rawPointsEarned Puntos obtenidos en el intento.
     * @param Exam $exam Examen con su escala de calificación.
     * @param float $totalExamWeight Suma de los pesos de los reactivos del examen.
     * @return float Calificación con dos decimales.
     */
    private function normalizeExamFraction(float $rawPointsEarned, Exam $exam, float $totalExamWeight): float
    {
        $totalCents = (int) round($totalExamWeight * 100);
        if (Exam::hasPublishableWeight($totalCents) && in_array($exam->grading_scale, ['0-10', '0-100'], true)) {
            // points_awarded y points_weight se almacenan en centésimos.
            $earnedCents = (int) round($rawPointsEarned * 100);
            $maximum = $exam->grading_scale === '0-10' ? 10 : 100;

            return round($earnedCents * $maximum / $totalCents, 2);
        }

        if ($exam->grading_scale === '0-10' && abs($totalExamWeight - 100.0) <= 0.05) {
            return round($rawPointsEarned / 10.0, 2);
        }

        return round($rawPointsEarned, 2);
    }
}
