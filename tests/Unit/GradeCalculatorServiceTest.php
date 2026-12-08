<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        GradeCalculatorServiceTest.php
 * Ubicación:      tests/Unit/GradeCalculatorServiceTest.php
 * Requerimiento:  RF-CAL-011, RF-CAL-014, RF-CAL-017, RF-CAL-020, RF-EVA-011
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Calificación definitiva en las escalas 0-10 y 0-100 con
 *                 ponderaciones de 99,99, 100 y 100,01, incluida la
 *                 tolerancia de 0,01 de la publicación.
 * ============================================================================
 */

namespace Tests\Unit;

use App\Models\Exam;
use App\Services\GradeCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GradeCalculatorServiceTest extends TestCase
{
    #[DataProvider('scores')]
    public function test_score_on_the_configured_scale(string $scale, float $weight, float $earned, float $expected): void
    {
        $exam = new Exam(['grading_scale' => $scale]);

        self::assertSame($expected, (new GradeCalculatorService())->normalizeScoreForExam($earned, $exam, $weight));
    }

    /** @return array<string, array{string, float, float, float}> */
    public static function scores(): array
    {
        return [
            'pleno bajo 100' => ['0-100', 99.99, 99.99, 100.0],
            'pleno exacto 100' => ['0-100', 100.0, 100.0, 100.0],
            'pleno sobre 100' => ['0-100', 100.01, 100.01, 100.0],
            'parcial bajo 100' => ['0-100', 99.99, 50.01, 50.02],
            'parcial sobre 100' => ['0-100', 100.01, 50.01, 50.0],
            'pleno sobre diez' => ['0-10', 100.01, 100.01, 10.0],
            'parcial sobre diez' => ['0-10', 100.01, 50.05, 5.0],
            'mitad de centésimo sobre diez' => ['0-10', 100.0, 50.05, 5.01],
            'sin puntos' => ['0-100', 99.99, 0.0, 0.0],
            'histórico en bruto' => ['0-10', 10.0, 7.5, 7.5],
            'histórico base cien' => ['0-100', 50.0, 35.0, 35.0],
            'histórico con tolerancia de conversión' => ['0-10', 99.97, 50.05, 5.01],
            'sin peso' => ['0-100', 0.0, 0.0, 0.0],
        ];
    }
}
