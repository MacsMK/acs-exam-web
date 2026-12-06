<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PublicPrivacyNoticeTest.php
 * Ubicación:      tests/Feature/Api/PublicPrivacyNoticeTest.php
 * Requerimiento:  RF-AUT-011, ADR-034
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 08/11/2026
 * Descripción:    api.v1.privacy.current (ADR-034): la app móvil lee el aviso
 *                 de privacidad vigente sin sesión, antes de registrarse
 *                 (RF-AUT-011), y el registro de alumno guarda la aceptación
 *                 de esa misma versión.
 * ============================================================================
 */

namespace Tests\Feature\Api;

use App\Models\PrivacyNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicPrivacyNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_reads_current_notice_without_accepted_flag(): void
    {
        PrivacyNotice::create([
            'version' => 'v1.0',
            'content' => 'Texto anterior.',
            'published_at' => now()->subDays(2),
        ]);
        PrivacyNotice::create([
            'version' => 'v2.0',
            'content' => 'Texto vigente del aviso.',
            'published_at' => now()->subMinute(),
        ]);
        $this->createScheduledNotice();

        $response = $this->getJson('/api/v1/privacy-notice/current');

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('data.version', 'v2.0');
        $response->assertJsonPath('data.title', 'Aviso de Privacidad v2.0');
        $response->assertJsonPath('data.content', 'Texto vigente del aviso.');
        $this->assertArrayNotHasKey('accepted', $response->json('data'));
    }

    public function test_current_notice_is_not_found_when_none_is_published(): void
    {
        $this->createScheduledNotice();

        $this->getJson('/api/v1/privacy-notice/current')->assertNotFound();
    }

    public function test_authenticated_notice_route_still_requires_a_token(): void
    {
        PrivacyNotice::create([
            'version' => 'v1.0',
            'content' => 'Contenido de prueba.',
            'published_at' => now()->subMinute(),
        ]);

        $this->getJson('/api/v1/privacy-notice')->assertUnauthorized();
    }

    public function test_student_registration_after_reading_the_notice_records_that_version(): void
    {
        $notice = PrivacyNotice::create([
            'version' => 'v3.0',
            'content' => 'Aviso mostrado antes del registro.',
            'published_at' => now()->subMinute(),
        ]);
        $this->createScheduledNotice();

        $this->getJson('/api/v1/privacy-notice/current')
            ->assertOk()
            ->assertJsonPath('data.version', 'v3.0');

        $response = $this->postJson('/api/v1/auth/register/student', [
            'first_name' => 'Luis',
            'last_name' => 'Pérez',
            'email' => 'luis.perez@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => true,
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('acs_privacy_acceptances', [
            'user_id' => $response->json('data.user_id'),
            'privacy_notice_id' => $notice->id,
        ]);
    }

    public function test_student_registration_requires_accepting_the_notice(): void
    {
        PrivacyNotice::create([
            'version' => 'v3.0',
            'content' => 'Aviso mostrado antes del registro.',
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->postJson('/api/v1/auth/register/student', [
            'first_name' => 'Luis',
            'last_name' => 'Pérez',
            'email' => 'luis.perez@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => false,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.accepts_privacy_notice.0', 'Debes aceptar el aviso de privacidad para continuar');
    }

    public function test_public_web_pages_only_offer_the_notice_already_in_force(): void
    {
        $notice = PrivacyNotice::create([
            'version' => 'v2.0',
            'content' => 'Texto vigente para el sitio web.',
            'published_at' => now()->subDay(),
        ]);
        $scheduled = $this->createScheduledNotice();

        $this->get('/')
            ->assertOk()
            ->assertViewHas('privacyNotice', fn (PrivacyNotice $candidate) => $candidate->is($notice))
            ->assertSeeText($notice->content)
            ->assertDontSeeText($scheduled->content);
        $this->get('/aviso-privacidad')
            ->assertOk()
            ->assertSeeText($notice->content)
            ->assertDontSeeText($scheduled->content);
    }

    public function test_authenticated_mobile_acceptance_uses_the_notice_already_in_force(): void
    {
        $notice = PrivacyNotice::create([
            'version' => 'v2.0',
            'content' => 'Texto vigente para el alumno.',
            'published_at' => now()->subDay(),
        ]);
        $this->createScheduledNotice();
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        $this->getJson('/api/v1/privacy-notice')
            ->assertOk()
            ->assertJsonPath('data.version', $notice->version)
            ->assertJsonPath('data.accepted', false);
        $this->postJson('/api/v1/privacy-notice/accept')->assertOk();
        $this->assertSame($notice->id, $student->privacyAcceptances()->sole()->privacy_notice_id);
    }

    public function test_mobile_registration_requires_a_notice_already_in_force(): void
    {
        $this->createScheduledNotice();

        $this->postJson('/api/v1/auth/register/student', [
            'first_name' => 'Ana',
            'last_name' => 'Prueba',
            'email' => 'aviso-programado@example.test',
            'password' => 'Demo1234',
            'password_confirmation' => 'Demo1234',
            'accepts_privacy_notice' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('accepts_privacy_notice');

        $this->assertDatabaseMissing('acs_users', ['email' => 'aviso-programado@example.test']);
        $this->assertDatabaseCount('acs_privacy_acceptances', 0);
    }

    private function createScheduledNotice(): PrivacyNotice
    {
        return PrivacyNotice::create([
            'version' => 'futura',
            'content' => 'Texto del aviso programado.',
            'published_at' => now()->addDay(),
        ]);
    }
}
