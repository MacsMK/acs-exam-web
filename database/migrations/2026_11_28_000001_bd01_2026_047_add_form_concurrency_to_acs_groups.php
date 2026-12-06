<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        2026_11_28_000001_bd01_2026_047_add_form_concurrency_to_acs_groups.php
 * Ubicación:      database/migrations/
 * Requerimiento:  RNF-CON-003, RF-GRU-001, ADR-064
 *                 (Formato BD-01 folio BD01-2026-047)
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 28/11/2026
 * Descripción:    Agrega a acs_groups la versión de edición (edit_version) y
 *                 la clave de alta (creation_key, única por docente), que
 *                 permiten reconocer el reenvío de un alta de grupo y
 *                 detectar ediciones concurrentes sin duplicar registros.
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aplica la migración: agrega edit_version y creation_key a acs_groups (BD01-2026-047).
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('acs_groups', function (Blueprint $table): void {
            $table->unsignedInteger('edit_version')->default(0);
            $table->char('creation_key', 64)->nullable();
            $table->unique(['teacher_id', 'creation_key']);
        });
    }

    /**
     * Revierte la migración: elimina el índice único y las dos columnas.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('acs_groups', function (Blueprint $table): void {
            $table->dropUnique(['teacher_id', 'creation_key']);
            $table->dropColumn(['edit_version', 'creation_key']);
        });
    }
};
