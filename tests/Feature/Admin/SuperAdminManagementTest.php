<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SuperAdminManagementTest.php
 * Ubicación:      tests/Feature/Admin/SuperAdminManagementTest.php
 * Requerimiento:  RF-ADM-001, RF-ADM-003..006, RF-SUS-004, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 09/11/2026
 * Descripción:    Panel del superadministrador: menú exclusivo del rol,
 *                 bloqueo del docente, suspensión y reactivación de cuentas
 *                 docentes, asignación de paquete y estado de pago, y regreso
 *                 al listado filtrado.
 * ============================================================================
 */

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\SubscriptionPackage;
use App\Models\TeacherSubscription;
use App\Models\TeacherVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeTeacherEvidenceScanner;
use Tests\TestCase;

class SuperAdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $teacher;
    private SubscriptionPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'super_admin',
            'first_name' => 'Admin',
            'last_name' => 'A-Code',
            'email' => 'admin.test@acode-solutions.test',
        ]);

        $this->teacher = User::factory()->create([
            'role' => 'teacher',
            'first_name' => 'Profesor',
            'last_name' => 'Prueba',
            'email' => 'profe.test@acode-solutions.test',
            'is_active' => true,
        ]);

        $this->package = SubscriptionPackage::create([
            'name' => 'Pro Departamental',
            'tier' => 'pro',
            'monthly_price' => 799.00,
            'max_groups' => 10,
            'max_questions' => 500,
            'max_active_exams' => 10,
            'max_concurrent_students' => 150,
            'ai_requests_limit' => 500,
            'is_active' => true,
        ]);
    }

    public function test_super_admin_sidebar_shows_only_admin_options(): void
    {
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $this->package->id,
            'payment_status' => 'paid',
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.teachers.index'));

        $response->assertOk();
        $response->assertSee('Panel de Administración');
        $response->assertSee('Gestión de Docentes');
        $response->assertSee('Pagado');
        $response->assertDontSee('Banco de preguntas');
        $response->assertDontSee('Suspendido (RW-05)');
        $response->assertDontSee('(RW-05)');
    }

    public function test_teacher_role_cannot_access_super_admin_panel(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('admin.teachers.index'));

        $response->assertForbidden();
    }

    public function test_super_admin_sets_account_status_with_a_reason_and_repeated_requests_do_not_invert_it(): void
    {
        $url = route('admin.teachers.status', $this->teacher);
        $this->actingAs($this->admin)
            ->patch($url, ['account_status' => 'suspended'])
            ->assertSessionHasErrors('account_status_reason');
        $this->assertTrue($this->teacher->fresh()->is_active);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->patch($url, ['account_status' => 'suspended', 'account_status_reason' => 'Incidencia de cuenta'])
                ->assertRedirect(route('admin.teachers.index'))
                ->assertSessionHas('status', "La cuenta del docente {$this->teacher->full_name} ha sido suspendida exitosamente.");
        }

        $this->assertFalse($this->teacher->fresh()->is_active);
        $logs = AuditLog::where('action', 'teacher.suspended')->where('auditable_id', $this->teacher->id)->get();
        $this->assertCount(1, $logs);
        $this->assertSame($this->admin->id, $logs->first()->user_id);
        $this->assertSame('Incidencia de cuenta', $logs->first()->new_values['reason']);
    }

    public function test_subscription_suspension_keeps_account_access_and_does_not_reset_dates_or_package(): void
    {
        $this->freezeTime();
        $subscription = TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $this->package->id,
            'payment_status' => 'overdue',
            'starts_at' => now()->subMonth(),
            'expires_at' => now()->subDay(),
            'auto_renew' => true,
            'card_last4' => '4242',
        ]);
        $operations = route('admin.operations.teacher', $this->teacher);
        $suspend = route('admin.teachers.subscription.suspend', $this->teacher);
        $payload = ['subscription_id' => $subscription->id, 'nonpayment_reason' => 'Terminó el periodo de reintentos sin pago'];

        $this->actingAs($this->admin)->get($operations)
            ->assertOk()->assertSeeText('Vigente durante los reintentos de cobro')
            ->assertDontSee('action="'.e($suspend).'"', false);
        $this->post($suspend, $payload)->assertSessionHasErrors('subscription_id');

        $this->travel(4)->days();
        $this->get($operations)->assertOk()->assertSee('action="'.e($suspend).'"', false);
        $this->post($suspend, $payload)->assertRedirect($operations)->assertSessionHas('status');
        $suspended = $subscription->fresh();
        $this->assertSame('suspended', $suspended->payment_status);
        $this->assertTrue($suspended->starts_at->eq($subscription->starts_at));
        $this->assertTrue($suspended->expires_at->eq($subscription->expires_at));
        $this->assertSame($subscription->subscription_package_id, $suspended->subscription_package_id);
        $this->assertTrue($this->teacher->fresh()->is_active);

        $url = route('admin.teachers.status', $this->teacher);
        $this->patch($url, ['account_status' => 'suspended', 'account_status_reason' => 'Incidencia de acceso'])->assertRedirect();
        $this->patch($url, ['account_status' => 'active', 'account_status_reason' => 'Incidencia de acceso resuelta'])->assertRedirect();
        $this->assertSame('suspended', $subscription->fresh()->payment_status);
        $this->assertDatabaseCount('acs_payment_transactions', 0);

        $this->get(route('admin.teachers.index'))->assertOk()->assertSeeText('Suspendida por impago');
        $this->actingAs($this->teacher->fresh())->get(route('teacher.subscription.checkout', $this->package))->assertOk();
    }

    public function test_teacher_management_forms_return_to_filtered_list_and_confirm_after_document_preview(): void
    {
        FakeTeacherEvidenceScanner::install();
        Storage::fake('local');
        $this->teacher->forceFill(['teacher_verification_status' => TeacherVerification::STATUS_PENDING])->save();
        $documentPath = UploadedFile::fake()->image('credencial.png')
            ->storeAs("teacher-verifications/{$this->teacher->id}", 'credencial.png', 'local');
        $this->teacher->teacherVerification()->create([
            'institution_name' => 'Plantel de prueba',
            'status' => TeacherVerification::STATUS_PENDING,
            'verification_method' => TeacherVerification::METHOD_DOCUMENT_REVIEW,
            'document_path' => $documentPath,
            'document_mime_type' => 'image/png',
            'submitted_at' => now(),
        ]);

        $filters = ['search' => $this->teacher->email, 'verification' => 'pending'];
        $listUrl = route('admin.teachers.index', $filters);
        $parameters = ['teacher' => $this->teacher, ...$filters];
        $statusUrl = route('admin.teachers.status', $parameters);
        $assignUrl = route('admin.teachers.assign', $parameters);
        $documentUrl = route('admin.teachers.verification.document', $this->teacher);
        $this->actingAs($this->admin)->withCookie(config('session.cookie'), Str::random(40));

        $actions = [
            ['suspended', "La cuenta del docente {$this->teacher->full_name} ha sido suspendida exitosamente."],
            ['active', "La cuenta del docente {$this->teacher->full_name} ha sido reactivada exitosamente."],
        ];
        foreach ($actions as [$status, $message]) {
            $this->get($listUrl)->assertOk()->assertSee('action="'.e($statusUrl).'"', false)
                ->assertSeeText('Abrir revisión')->assertSeeText('Sin plan')->assertDontSee('action="'.e($assignUrl).'"', false);
            $this->get($documentUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertSame($documentUrl, session()->previousUrl());

            $response = $this->patch($statusUrl, ['account_status' => $status, 'account_status_reason' => 'Seguimiento de incidencia'])
                ->assertRedirect($listUrl)
                ->assertSessionHas('status', $message);
            $this->followRedirects($response)->assertOk()->assertSeeText($message);
        }

        $this->post($assignUrl, ['subscription_package_id' => $this->package->id, 'payment_status' => 'pending'])
            ->assertForbidden();
        $this->assertTrue($this->teacher->fresh()->is_active);
        $this->assertNull($this->teacher->fresh()->subscription);
        $this->assertNull($this->teacher->teacherVerification()->firstOrFail()->plan_onboarding_completed_at);
        Storage::disk('local')->assertExists($documentPath);
    }

    public function test_super_admin_cannot_assign_invalid_payment_status(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.teachers.assign', $this->teacher), [
            'subscription_package_id' => $this->package->id,
            'payment_status' => 'suspended',
        ]);

        $response->assertSessionHasErrors('payment_status');
    }

    public function test_rejected_teacher_and_suspended_account_cannot_receive_assignments(): void
    {
        $rejected = User::factory()->rejectedVerification()->create();
        $suspended = User::factory()->teacher()->inactive()->create();

        $this->actingAs($this->admin);
        foreach ([$rejected, $suspended] as $teacher) {
            $assignUrl = route('admin.teachers.assign', $teacher);
            $this->get(route('admin.teachers.index', ['search' => $teacher->email]))
                ->assertOk()->assertDontSee('action="'.e($assignUrl).'"', false);
            $this->post($assignUrl, ['subscription_package_id' => $this->package->id, 'payment_status' => 'pending'])
                ->assertForbidden();
            $this->assertNull($teacher->fresh()->subscription);
        }
    }
}
