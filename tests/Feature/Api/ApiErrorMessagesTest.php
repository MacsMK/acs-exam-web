<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ApiErrorMessagesTest.php
 * Ubicación:      tests/Feature/Api/ApiErrorMessagesTest.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que la API v1 responda en español, sin claves de
 *                 traducción ni nombres internos de modelos, en rutas
 *                 inexistentes, métodos no permitidos, límites de
 *                 solicitudes, registros no encontrados y validaciones sin
 *                 mensaje propio.
 * ============================================================================
 */

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiErrorMessagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Las rutas inexistentes, los métodos no permitidos y el código de verificación responden en español.
     *
     * @return void
     */
    public function test_routing_errors_are_in_spanish(): void
    {
        $this->getJson('/api/v1/ruta-que-no-existe')
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');

        $this->deleteJson('/api/v1/privacy-notice/current')
            ->assertStatus(405)
            ->assertJsonPath('message', 'Método no permitido para este recurso.');

        $this->postJson('/api/v1/auth/two-factor', ['user_id' => 'abc', 'code' => '123456'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'El usuario no tiene un formato válido');
    }

    /**
     * El límite de solicitudes responde en español.
     *
     * @return void
     */
    public function test_throttled_requests_are_in_spanish(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/two-factor/resend', ['email' => 'nadie@acode-solutions.test']);
        }

        $this->postJson('/api/v1/auth/two-factor/resend', ['email' => 'nadie@acode-solutions.test'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Demasiadas solicitudes. Espera un momento e inténtalo de nuevo.');
    }

    /**
     * Un registro inexistente no revela el nombre interno del modelo.
     *
     * @return void
     */
    public function test_missing_records_do_not_expose_model_names(): void
    {
        $this->seed();
        Sanctum::actingAs(User::where('email', 'alumno0.demo@acode-solutions.test')->firstOrFail());

        $this->getJson('/api/v1/grades/999999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');
    }

    /**
     * Las reglas sin mensaje propio usan los mensajes en español.
     *
     * @return void
     */
    public function test_validation_without_custom_message_is_in_spanish(): void
    {
        $this->seed();
        Sanctum::actingAs(User::where('email', 'alumno0.demo@acode-solutions.test')->firstOrFail());

        $this->postJson('/api/v1/devices', ['token' => ['x'], 'platform' => 'android'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El campo token del dispositivo no tiene un formato válido');

        $this->postJson('/api/v1/exams/take', ['exam_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El campo examen debe ser un número entero');
    }

    /**
     * El resumen de errores de las respuestas JSON de la web está en español.
     *
     * @return void
     */
    public function test_web_json_validation_summary_is_in_spanish(): void
    {
        $this->postJson('/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', static fn (string $message): bool => str_ends_with($message, '(y 1 error más)'));
    }
}
