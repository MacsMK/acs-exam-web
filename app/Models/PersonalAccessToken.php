<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PersonalAccessToken.php
 * Ubicación:      app/Models/PersonalAccessToken.php
 * Requerimiento:  RF-AUT-005
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Token de Sanctum apuntando a la tabla con el prefijo
 *                 institucional (acs_personal_access_tokens). Se registra en
 *                 AppServiceProvider::boot() con
 *                 Sanctum::usePersonalAccessTokenModel(self::class).
 * ============================================================================
 */

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $table = 'acs_personal_access_tokens';
}
