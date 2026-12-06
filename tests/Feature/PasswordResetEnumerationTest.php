<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PasswordResetEnumerationTest.php
 * Ubicación:      tests/Feature/PasswordResetEnumerationTest.php
 * Requerimiento:  RF-AUT-016, RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que pedir dos veces el enlace de recuperación
 *                 responda igual para un correo registrado y para uno no
 *                 registrado, sin revelar cuáles correos existen.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetEnumerationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * El segundo pedido de un correo registrado responde igual que uno inexistente.
     *
     * @return void
     */
    public function test_repeated_request_does_not_reveal_registered_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'registrado@example.test']);
        $uniform = 'Si el correo electrónico está registrado en la plataforma, recibirás un enlace para restablecer tu contraseña.';

        foreach ([$user->email, $user->email, 'inexistente@example.test', 'inexistente@example.test'] as $email) {
            $this->from('/olvide-contrasena')
                ->post('/olvide-contrasena', ['email' => $email])
                ->assertRedirect('/olvide-contrasena')
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', $uniform);
        }
    }
}
