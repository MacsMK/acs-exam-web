<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        WebRegistrationPrivacyTest.php
 * Ubicación:      tests/Feature/WebRegistrationPrivacyTest.php
 * Requerimiento:  RF-AUT-001, RF-AUT-002, RF-AUT-011
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Registro por navegador (alumno y docente) con aceptación
 *                 del aviso de privacidad versionado: las vistas envían el id
 *                 del aviso vigente, el servidor registra la aceptación con
 *                 la IP y rechaza un aviso desactualizado o ausente
 *                 (RF-AUT-001, RF-AUT-002, RF-AUT-011 — MPW-V3 §7.3, §8.6.1).
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\PrivacyAcceptance;
use App\Models\PrivacyNotice;
use App\Models\TeacherInvitationCode;
use App\Models\TeacherVerification;
use App\Models\User;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use Egulias\EmailValidator\Validation\DNSRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\FakeDnsGetRecordWrapper;
use Tests\Support\FakeTeacherEvidenceScanner;
use Tests\TestCase;

class WebRegistrationPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_views_send_current_notice_id_and_show_its_version_and_text(): void
    {
        $notice = PrivacyNotice::create([
            'version' => '3.1',
            'content' => 'Texto del aviso vigente para la prueba.',
            'published_at' => now()->subMinute(),
        ]);

        foreach (['auth.register.student.show', 'auth.register.teacher.show'] as $route) {
            $response = $this->get(route($route));

            $response->assertOk();
            $response->assertSee('name="privacy_notice_id" value="'.$notice->id.'"', false);
            $response->assertSee('Versión 3.1');
            $response->assertSee('Texto del aviso vigente para la prueba.');
            $response->assertSee('id="register-form"', false);
        }
    }

    public function test_notice_not_yet_published_is_not_offered(): void
    {
        PrivacyNotice::create([
            'version' => '9.9',
            'content' => 'Aviso futuro.',
            'published_at' => now()->addDay(),
        ]);

        $response = $this->get(route('auth.register.student.show'));

        $response->assertOk();
        $response->assertDontSee('name="privacy_notice_id"', false);
        $response->assertDontSee('Aviso futuro.');
    }

    public function test_teacher_email_is_validated_before_accreditation(): void
    {
        $this->fakeDnsWithMissingSubdomain();
        $existing = User::factory()->create(['email' => 'docente@example.test']);
        $url = route('auth.register.teacher.email.validate');

        $this->get(route('auth.register.teacher.show'))
            ->assertSee('data-email-validation-url="'.route('auth.register.teacher.email.validate', absolute: false).'"', false);

        $this->postJson($url, ['email' => 'docente@ejemplo.invalid'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'El correo electrónico no tiene un formato válido');

        $this->postJson($url, ['email' => 'docente@sin-registro.validado.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'El correo electrónico no tiene un formato válido');

        $this->postJson($url, ['email' => 'nuevo@validado.com'])->assertNoContent();
        $this->postJson($url, ['email' => $existing->email])->assertNoContent();
        $this->assertDatabaseMissing('acs_users', ['email' => 'nuevo@validado.com']);

        $this->post(route('auth.register.teacher.store'), ['email' => $existing->email])
            ->assertSessionHasErrors(['email' => 'Este correo electrónico ya está registrado']);
    }

    public function test_student_registration_rejects_missing_email_subdomain_and_opens_2fa_after_correction(): void
    {
        $this->fakeDnsWithMissingSubdomain();

        $notice = PrivacyNotice::create([
            'version' => '1.0',
            'content' => 'Aviso vigente.',
            'published_at' => now()->subMinute(),
        ]);

        $payload = [
            'privacy_notice_id' => (string) $notice->id,
            'first_name' => 'Ana María',
            'last_name' => 'López',
            'email' => 'ana.web@sin-registro.validado.com',
            'phone' => '5512345678',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => '1',
        ];

        $form = route('auth.register.student.show');
        $submit = route('auth.register.student.store');
        $message = 'El correo electrónico no tiene un formato válido';

        $this->from($form)->post($submit, $payload)
            ->assertRedirect($form)
            ->assertSessionHasErrors(['email' => $message])
            ->assertSessionMissing('pending_2fa_user_id');

        $this->postJson(route('api.v1.auth.register.student'), $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', $message);
        $this->assertDatabaseMissing('acs_users', ['email' => $payload['email']]);

        $payload['email'] = 'ana.web@validado.com';
        $response = $this->post($submit, $payload);

        $user = User::where('email', $payload['email'])->firstOrFail();

        $response->assertRedirect(route('auth.verify-2fa.show', ['user' => $user->id]));
        $response->assertSessionHas('pending_2fa_user_id', $user->id);

        $this->assertDatabaseHas('acs_privacy_acceptances', [
            'user_id' => $user->id,
            'privacy_notice_id' => $notice->id,
        ]);
        $this->assertNotNull(
            PrivacyAcceptance::where('user_id', $user->id)->value('ip_address')
        );
    }

    public function test_teacher_web_registration_requires_phone_and_current_notice(): void
    {
        FakeTeacherEvidenceScanner::install();
        Storage::fake('local');
        Mail::fake();

        $notice = PrivacyNotice::create([
            'version' => '1.0',
            'content' => 'Aviso vigente.',
            'published_at' => now()->subMinute(),
        ]);

        $basePayload = [
            'privacy_notice_id' => (string) $notice->id,
            'first_name' => 'Fernando',
            'last_name' => 'Castillo',
            'email' => 'fer.web@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => '1',
        ];

        $openVerificationFields = [
            'institution_name' => 'Universidad Autónoma Metropolitana',
            'verification_document' => FakeTeacherEvidenceScanner::originalPdf('credencial.pdf'),
        ];

        // Docente: el teléfono es obligatorio (RF-AUT-002).
        $this->post(route('auth.register.teacher.store'), $basePayload + $openVerificationFields)
            ->assertSessionHasErrors('phone');
        $this->assertDatabaseMissing('acs_users', ['email' => 'fer.web@example.test']);

        // Docente: sin código institucional ni comprobante, exige institución y comprobante (ADR-057).
        $this->post(route('auth.register.teacher.store'), $basePayload + ['phone' => '5598765432'])
            ->assertSessionHasErrors(['institution_name', 'verification_document']);
        $this->assertDatabaseMissing('acs_users', ['email' => 'fer.web@example.test']);

        // Vía abierta simplificada: teléfono + aviso vigente + institución + comprobante válido.
        $this->post(route('auth.register.teacher.store'), $basePayload + [
            'phone' => '5598765432',
            'institution_name' => 'Universidad Autónoma Metropolitana',
            'verification_document' => FakeTeacherEvidenceScanner::originalPdf('credencial.pdf'),
        ])->assertSessionHasNoErrors();

        $openTeacher = User::where('email', 'fer.web@example.test')->firstOrFail();
        $this->assertSame('teacher', $openTeacher->role);
        $this->assertSame(TeacherVerification::STATUS_PENDING, $openTeacher->teacher_verification_status);
        $this->assertDatabaseHas('acs_privacy_acceptances', [
            'user_id' => $openTeacher->id,
            'privacy_notice_id' => $notice->id,
        ]);

        // Vía rápida con código institucional válido + teléfono + aviso vigente (sin comprobante).
        $admin = User::factory()->create(['role' => 'super_admin']);
        $invitation = TeacherInvitationCode::create([
            'code' => 'UAM-9182-7364',
            'institution_name' => 'Universidad Autónoma Metropolitana',
            'max_uses' => 5,
            'uses_count' => 0,
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->post(route('auth.register.teacher.store'), [
            'privacy_notice_id' => (string) $notice->id,
            'first_name' => 'Gabriela',
            'last_name' => 'Navarro',
            'email' => 'gaby.codigo@uam.mx',
            'phone' => '5511223344',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => '1',
            'invitation_code' => $invitation->code,
        ])->assertSessionHasNoErrors();

        $fastTrackTeacher = User::where('email', 'gaby.codigo@uam.mx')->firstOrFail();
        $this->assertSame(TeacherVerification::STATUS_APPROVED, $fastTrackTeacher->teacher_verification_status);
        $this->assertDatabaseHas('acs_privacy_acceptances', [
            'user_id' => $fastTrackTeacher->id,
            'privacy_notice_id' => $notice->id,
        ]);
    }

    public function test_registration_is_rejected_when_notice_changed_or_is_missing(): void
    {
        $old = PrivacyNotice::create([
            'version' => '1.0',
            'content' => 'Primer aviso.',
            'published_at' => now()->subHours(2),
        ]);
        PrivacyNotice::create([
            'version' => '2.0',
            'content' => 'Aviso actualizado.',
            'published_at' => now()->subHour(),
        ]);

        $base = [
            'first_name' => 'Luis',
            'last_name' => 'Pérez',
            'email' => 'luis.web@example.test',
            'phone' => '5512345678',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => '1',
        ];

        // Se mostró la versión 1.0 y mientras tanto se publicó la 2.0.
        $this->post(route('auth.register.student.store'), $base + ['privacy_notice_id' => (string) $old->id])
            ->assertSessionHasErrors('accepts_privacy_notice');

        // Sin id de aviso (formulario manipulado).
        $this->post(route('auth.register.student.store'), $base)
            ->assertSessionHasErrors('accepts_privacy_notice');

        $this->assertDatabaseMissing('acs_users', ['email' => 'luis.web@example.test']);
        $this->assertDatabaseCount('acs_privacy_acceptances', 0);
    }

    private function fakeDnsWithMissingSubdomain(): void
    {
        $this->instance(DNSGetRecordWrapper::class, new class extends FakeDnsGetRecordWrapper
        {
            public function getRecords(string $host, int $type): DNSRecords
            {
                return $host === 'sin-registro.validado.com' ? new DNSRecords([]) : parent::getRecords($host, $type);
            }
        });
    }
}
