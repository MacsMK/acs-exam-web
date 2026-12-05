<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        QueryParameterRobustnessTest.php
 * Ubicación:      tests/Feature/QueryParameterRobustnessTest.php
 * Requerimiento:  ACT-WEB-066 (robustez ante parámetros manipulados)
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que las pantallas con filtros respondan con
 *                 normalidad cuando un parámetro de la URL se manipula como
 *                 arreglo (?search[]=x), en lugar de producir un error 500.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueryParameterRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private const ARRAY_QUERY = '?search[]=x&status[]=x&verification[]=x&question_type[]=x&subject_tag[]=x&codigo[]=x&email[]=x';

    /**
     * Las pantallas públicas ignoran los parámetros manipulados.
     *
     * @return void
     */
    public function test_public_pages_ignore_array_query_parameters(): void
    {
        $this->get('/register/docente' . self::ARRAY_QUERY)->assertOk();
        $this->get('/restablecer-contrasena/token-de-prueba' . self::ARRAY_QUERY)->assertOk();
    }

    /**
     * Los listados del docente y del administrador ignoran los parámetros manipulados.
     *
     * @return void
     */
    public function test_filtered_listings_ignore_array_query_parameters(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();
        $admin = User::where('email', 'admin@acode-solutions.test')->firstOrFail();

        foreach (['/exams', '/questions', '/questions/create'] as $uri) {
            $this->actingAs($teacher)->get($uri . self::ARRAY_QUERY)->assertOk();
        }

        $this->actingAs($admin)->get('/admin/docentes' . self::ARRAY_QUERY)->assertOk();
    }

    /**
     * Los parámetros de texto siguen llegando a los filtros.
     *
     * @return void
     */
    public function test_scalar_query_parameters_still_filter(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();

        $this->actingAs($teacher)->get('/exams?search=texto-que-no-existe')
            ->assertOk()
            ->assertViewHas('filters', fn (array $filters): bool => ($filters['search'] ?? null) === 'texto-que-no-existe');
    }
}
