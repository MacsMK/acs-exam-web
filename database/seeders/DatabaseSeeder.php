<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        DatabaseSeeder.php
 * Ubicación:      database/seeders/DatabaseSeeder.php
 * Requerimiento:  RNF-TEC-001, RNF-TEC-003
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Semilla principal de la base de demostración: ejecuta en
 *                 orden las semillas de aviso de privacidad, paquetes de
 *                 suscripción, usuarios, grupo, banco de preguntas y examen,
 *                 para dejar la plataforma lista con «migrate:fresh --seed».
 * ============================================================================
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PrivacySeeder::class,
            SubscriptionPackageSeeder::class,
            UserSeeder::class,
            GroupSeeder::class,
            QuestionBankSeeder::class,
            ExamSeeder::class,
        ]);
    }
}
