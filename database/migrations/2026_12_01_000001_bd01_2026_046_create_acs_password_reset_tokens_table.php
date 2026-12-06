<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        2026_12_01_000001_bd01_2026_046_create_acs_password_reset_tokens_table.php
 * Ubicación:      database/migrations/
 * Requerimiento:  RF-AUT-016, MBD-V3 §3.3
 *                 (Formato BD-01 folio BD01-2026-046)
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 01/12/2026
 * Descripción:    Crea la tabla acs_password_reset_tokens con el prefijo
 *                 institucional acs_ (MBD-V3) para el almacenamiento seguro
 *                 de tokens temporales de restablecimiento de contraseña.
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acs_password_reset_tokens')) {
            Schema::create('acs_password_reset_tokens', function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acs_password_reset_tokens');
    }
};
