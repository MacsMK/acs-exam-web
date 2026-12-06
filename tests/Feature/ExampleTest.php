<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ExampleTest.php
 * Ubicación:      tests/Feature/ExampleTest.php
 * Requerimiento:  RF-SUS-001
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    La raíz del sitio muestra la página de inicio aunque el
 *                 catálogo de paquetes esté vacío.
 * ============================================================================
 */

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_root_renders_the_landing_page_with_an_empty_catalog(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSeeText('A-Code Solutions');
        $response->assertSee('id="planes"', false);
        $response->assertSeeText('Por el momento no hay planes de pago disponibles.');
        $response->assertSeeText('Prueba gratuita sin tarjeta');
    }
}
