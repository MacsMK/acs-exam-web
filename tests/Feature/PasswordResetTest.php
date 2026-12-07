<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PasswordResetTest.php
 * Ubicación:      tests/Feature/PasswordResetTest.php
 * Requerimiento:  RF-AUT-016
 * Autor:          Mejía Espinosa Uriel
 * Versión:        1.0.0
 * Fecha Creación: 01/12/2026
 * Descripción:    Recuperación de contraseña web: enlace en el inicio de
 *                 sesión, solicitud con respuesta uniforme sin revelar
 *                 correos registrados, pantalla de restablecimiento y rechazo
 *                 de tokens inválidos.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_shows_forgot_password_link(): void
    {
        $response = $this->get(route('auth.login.show'));

        $response->assertOk();
        $response->assertSee(route('password.request'));
        $response->assertSee('¿Olvidaste tu contraseña?');
    }

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
        $response->assertSee('Recuperar Contraseña');
    }

    public function test_reset_password_link_can_be_requested_for_existing_user(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'Docente@acode.solutions',
        ]);

        $response = $this->post(route('password.email'), [
            'email' => 'docente@acode.solutions',
        ]);

        $response->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertDatabaseHas('acs_password_reset_tokens', ['email' => 'Docente@acode.solutions']);
    }

    public function test_forgot_password_returns_uniform_status_for_unknown_email(): void
    {
        Notification::fake();

        $response = $this->post(route('password.email'), [
            'email' => 'inexistente@acode.solutions',
        ]);

        $response->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_reset_password_screen_renders_with_adr066_keyboard_controls(): void
    {
        $response = $this->get(route('password.reset', ['token' => 'fake-token', 'email' => 'docente@acode.solutions']));

        $response->assertOk();
        $response->assertSee('Restablecer Contraseña');
        $response->assertSee('aria-controls="password"', false);
        $response->assertSee('aria-controls="password_confirmation"', false);
        $response->assertDontSee('tabindex="-1"', false);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'Docente@acode.solutions',
            'password' => Hash::make('OldPassword123'),
        ]);
        $user->createToken('mobile-test');

        $token = Password::broker()->createToken($user);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'docente@acode.solutions',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ]);

        $response->assertRedirect(route('auth.login.show'));
        $response->assertSessionHas('status');

        $user->refresh();
        $this->assertSame('Docente@acode.solutions', $user->email);
        $this->assertDatabaseMissing('acs_password_reset_tokens', ['email' => $user->email]);
        $this->assertTrue(Hash::check('NewPassword123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_ambiguous_legacy_addresses_cannot_select_an_account_for_recovery_or_login(): void
    {
        Notification::fake();
        $first = User::factory()->create(['email' => 'Docente@example.test', 'password' => 'Original2026']);
        $second = User::factory()->create(['email' => 'docente@example.test', 'password' => 'OtraClave2026']);
        $token = Password::broker()->createToken($first);

        $this->post(route('password.email'), ['email' => $second->email])->assertSessionHas('status');
        Notification::assertNothingSent();
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $first->email,
            'password' => 'ClaveDistinta2026',
            'password_confirmation' => 'ClaveDistinta2026',
        ])->assertSessionHasErrors('email');
        $this->post(route('auth.login.store'), [
            'email' => $first->email,
            'password' => 'Original2026',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('Original2026', $first->fresh()->password));
        $this->assertTrue(Hash::check('OtraClave2026', $second->fresh()->password));
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'docente@acode.solutions',
            'password' => Hash::make('OldPassword123'),
        ]);

        $response = $this->from(route('password.reset', ['token' => 'invalid-token']))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => 'docente@acode.solutions',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ]);

        $response->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('OldPassword123', $user->fresh()->password));
    }
}
