<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SecurityHeadersTest.php
 * Ubicación:      tests/Feature/SecurityHeadersTest.php
 * Requerimiento:  ACT-WEB-067 (encabezados de seguridad HTTP)
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que las páginas web y las respuestas de la API
 *                 incluyan los encabezados X-Frame-Options,
 *                 X-Content-Type-Options y Referrer-Policy.
 * ============================================================================
 */

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * La página de inicio de sesión y la API responden con los encabezados de seguridad.
     *
     * @return void
     */
    public function test_web_and_api_responses_include_security_headers(): void
    {
        foreach ([$this->get('/login'), $this->getJson('/api/v1/exams')] as $response) {
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }
}
