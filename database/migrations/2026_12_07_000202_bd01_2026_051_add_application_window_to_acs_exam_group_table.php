<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        2026_12_07_000202_bd01_2026_051_add_application_window_to_acs_exam_group_table.php
 * Ubicación:      database/migrations/
 * Requerimiento:  RF-EXA-016, RF-EXA-017
 * Actividad:      ACT-WEB-078
 * Folio BD-01:    BD01-2026-051
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Agrega a cada aplicación (examen asignado a un grupo) una
 *                 apertura y una hora límite de inicio propias. Si quedan
 *                 vacías se usa la programación común del examen. La
 *                 programación propia debe quedar dentro de la común (DE-03,
 *                 acuerdo del 07/12/2026).
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acs_exam_group', function (Blueprint $table): void {
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acs_exam_group', function (Blueprint $table): void {
            $table->dropColumn(['starts_at', 'ends_at']);
        });
    }
};
