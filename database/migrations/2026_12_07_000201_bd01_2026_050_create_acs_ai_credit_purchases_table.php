<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        2026_12_07_000201_bd01_2026_050_create_acs_ai_credit_purchases_table.php
 * Ubicación:      database/migrations/
 * Requerimiento:  RF-IAR-008 (Adquisición de créditos de IA), RF-ADM-010
 * Actividad:      ACT-WEB-078
 * Folio BD-01:    BD01-2026-050
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Crea acs_ai_credit_purchases para registrar los paquetes de
 *                 créditos de IA comprados aparte del paquete docente y su
 *                 saldo pendiente. Los créditos comprados no caducan y se
 *                 usan después de la cuota del ciclo (DE-03, acuerdo del
 *                 07/12/2026).
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acs_ai_credit_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('acs_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()
                ->constrained('acs_payment_transactions')->nullOnDelete();
            $table->unsignedInteger('credits');
            $table->unsignedInteger('credits_remaining');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('MXN');
            $table->timestamps();
            $table->index(['teacher_id', 'credits_remaining']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acs_ai_credit_purchases');
    }
};
