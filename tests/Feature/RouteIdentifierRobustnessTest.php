<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        RouteIdentifierRobustnessTest.php
 * Ubicación:      tests/Feature/RouteIdentifierRobustnessTest.php
 * Requerimiento:  RNF-SEG-010, RF-GRU-007
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que un identificador de ruta no numérico o fuera
 *                 del rango de BIGINT responda 404 en lugar de un error 500
 *                 (también en las rutas con whereNumber y en la API),
 *                 y que unirse a un grupo con un folio manipulado como
 *                 arreglo muestre su mensaje en español.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteIdentifierRobustnessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Los identificadores inválidos del alumno responden 404.
     *
     * @return void
     */
    public function test_invalid_identifiers_respond_404_for_students(): void
    {
        $this->seed();
        $student = User::where('email', 'alumno0.demo@acode-solutions.test')->firstOrFail();

        foreach (['/intentos/abc', '/intentos/99999999999999999999', '/intentos/abc/resultado', '/mis-calificaciones/abc'] as $uri) {
            $this->actingAs($student)->get($uri)->assertNotFound();
        }

        $this->actingAs($student)->post('/intentos/abc/responder')->assertNotFound();
    }

    /**
     * Los identificadores inválidos del docente responden 404.
     *
     * @return void
     */
    public function test_invalid_identifiers_respond_404_for_teachers(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();

        foreach (['/groups/abc', '/groups/abc/periodos', '/exams/abc/edit', '/questions/abc'] as $uri) {
            $this->actingAs($teacher)->get($uri)->assertNotFound();
        }
    }

    /**
     * Un folio enviado como arreglo regresa con su mensaje en español.
     *
     * @return void
     */
    public function test_join_with_array_folio_shows_spanish_message(): void
    {
        $this->seed();
        $student = User::where('email', 'alumno0.demo@acode-solutions.test')->firstOrFail();

        $this->actingAs($student)
            ->from('/grupos/unirse')
            ->post('/grupos/unirse', ['access_folio' => ['x']])
            ->assertRedirect('/grupos/unirse')
            ->assertSessionHasErrors(['access_folio' => 'El folio de acceso no tiene un formato válido']);
    }

    /**
     * Un identificador mayor que BIGINT en rutas con whereNumber responde 404.
     *
     * @return void
     */
    public function test_identifiers_out_of_bigint_range_respond_404(): void
    {
        $this->seed();
        $big = '99999999999999999999';
        $admin = User::where('email', 'admin@acode-solutions.test')->firstOrFail();
        $student = User::where('email', 'alumno0.demo@acode-solutions.test')->firstOrFail();

        $this->actingAs($admin)->get("/admin/docentes/{$big}/operaciones")->assertNotFound();
        $this->actingAs($admin)->post("/admin/docentes/{$big}/toggle")->assertNotFound();
        $this->actingAs($student)->postJson("/intentos/{$big}/presencia")->assertNotFound();

        Sanctum::actingAs($student);
        $this->getJson("/api/v1/grades/{$big}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');
    }
}
