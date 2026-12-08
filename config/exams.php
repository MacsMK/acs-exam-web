<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        exams.php
 * Ubicación:      config/exams.php
 * Requerimiento:  RF-EXA-012, RF-EXA-043
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.1.0
 * Fecha Creación: 23/11/2026
 * Descripción:    Configura los paquetes habilitados y el cierre de la navegación libre.
 * ============================================================================
 */

return [
    // RF-EXA-012. Paquetes con modalidad libre: Avanzado y Pro (DE-03, acuerdo del 07/12/2026,
    // pendiente de confirmación del cliente).
    'free_navigation_tiers' => ['advanced', 'pro'],
    // RF-EXA-043. Al vencer el plazo se entregan las respuestas guardadas, sin margen adicional
    // (DE-03, acuerdo del 07/12/2026).
    'free_submission_grace_seconds' => 0,
];
