<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SubscriptionLimitServiceTest.php
 * Ubicación:      tests/Feature/SubscriptionLimitServiceTest.php
 * Requerimiento:  RF-SUS-007..010, RF-GRU-014, RF-GRU-020
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 08/11/2026
 * Descripción:    Pruebas automatizadas del servicio transaccional de límites
 *                 y cuotas SaaS (RF-SUS-001..015, RF-SUS-010, RW-01..04).
 * ============================================================================
 */

namespace Tests\Feature;

use App\Exceptions\SubscriptionLimitExceededException;
use App\Models\AiCreditUsage;
use App\Models\Group;
use App\Models\Exam;
use App\Models\MultipleChoiceItem;
use App\Models\Question;
use App\Models\SubscriptionPackage;
use App\Models\TeacherSubscription;
use App\Models\User;
use App\Services\GroupEnrollmentService;
use App\Services\SubscriptionLimitService;
use App\Services\TeacherSubscriptionService;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubscriptionLimitServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private SubscriptionLimitService $limitService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SubscriptionPackageSeeder::class);

        $this->teacher = User::factory()->create([
            'role' => 'teacher',
            'is_active' => true,
        ]);

        $this->limitService = app(SubscriptionLimitService::class);
    }

    public function test_freemium_teacher_can_create_first_group(): void
    {
        $this->expectNotToPerformAssertions();

        $this->limitService->ensureCanCreateGroup($this->teacher);
    }

    public function test_freemium_teacher_cannot_create_second_group_even_if_first_is_closed(): void
    {
        // Primer grupo histórico
        Group::create([
            'teacher_id' => $this->teacher->id,
            'name' => 'Grupo 101',
            'access_folio' => 'GRP-101',
            'is_closed' => true, // Cerrado
        ]);

        $this->expectException(SubscriptionLimitExceededException::class);
        $this->expectExceptionMessage('El beneficio de prueba gratuita permite crear un máximo histórico de 1 grupo');

        $this->limitService->ensureCanCreateGroup($this->teacher);
    }

    public function test_freemium_teacher_cannot_exceed_50_questions(): void
    {
        $variant = MultipleChoiceItem::create([
            'options_payload' => ['A', 'B'],
            'correct_option_index' => 0,
        ]);

        // 50 reactivos previos
        for ($i = 1; $i <= 50; $i++) {
            Question::create([
                'teacher_id' => $this->teacher->id,
                'title' => "Reactivo {$i}",
                'stem' => "Enunciado {$i}",
                'question_type' => 'multiple_choice',
                'default_points' => 1.0,
                'default_time_seconds' => 60,
                'questionable_type' => MultipleChoiceItem::class,
                'questionable_id' => $variant->id,
            ]);
        }

        $this->expectException(SubscriptionLimitExceededException::class);
        $this->expectExceptionMessage('No es posible registrar 1 reactivo(s). Tu cuenta gratuita tiene registrados 50/50 reactivos permitidos.');

        $this->limitService->ensureCanCreateQuestions($this->teacher, 1);
    }

    public function test_basic_plan_teacher_can_create_up_to_3_active_groups(): void
    {
        $basicPackage = SubscriptionPackage::where('tier', 'basic')->firstOrFail();

        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $basicPackage->id,
            'payment_status' => 'paid',
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        // Crea 3 grupos activos
        for ($i = 1; $i <= 3; $i++) {
            Group::create([
                'teacher_id' => $this->teacher->id,
                'name' => "Grupo {$i}",
                'access_folio' => "FOLIO-{$i}",
                'is_closed' => false,
            ]);
        }

        // El 4to debe ser rechazado
        $this->expectException(SubscriptionLimitExceededException::class);
        $this->expectExceptionMessage('Has alcanzado el límite de 3 grupos activos de tu paquete Básico');

        $this->limitService->ensureCanCreateGroup($this->teacher);
    }

    public function test_basic_plan_allows_new_group_when_previous_is_closed(): void
    {
        $basicPackage = SubscriptionPackage::where('tier', 'basic')->firstOrFail();

        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $basicPackage->id,
            'payment_status' => 'paid',
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        // 2 activos y 1 cerrado
        Group::create([
            'teacher_id' => $this->teacher->id,
            'name' => 'Grupo 1',
            'access_folio' => 'FOL-01',
            'is_closed' => false,
        ]);
        Group::create([
            'teacher_id' => $this->teacher->id,
            'name' => 'Grupo 2',
            'access_folio' => 'FOL-02',
            'is_closed' => false,
        ]);
        Group::create([
            'teacher_id' => $this->teacher->id,
            'name' => 'Grupo 3 Cerrado',
            'access_folio' => 'FOL-03',
            'is_closed' => true,
        ]);

        // Total activos: 2 < 3 -> Permitido
        $this->expectNotToPerformAssertions();
        $this->limitService->ensureCanCreateGroup($this->teacher);
    }

    public function test_student_cannot_join_if_group_reaches_capacity(): void
    {
        $group = Group::create([
            'teacher_id' => $this->teacher->id,
            'name' => 'Grupo Masivo',
            'access_folio' => 'GRP-MAX',
            'is_closed' => false,
        ]);

        // Agregamos 40 alumnos (límite freemium)
        $students = User::factory()->count(40)->create(['role' => 'student']);
        foreach ($students as $student) {
            $group->students()->attach($student->id, ['joined_at' => now()]);
        }

        $newStudent = User::factory()->create(['role' => 'student']);
        $enrollmentService = app(GroupEnrollmentService::class);

        $this->expectException(SubscriptionLimitExceededException::class);
        $this->expectExceptionMessage('Este grupo escolar ha alcanzado su capacidad máxima permitida de 40 alumnos.');

        $enrollmentService->joinByFolio($newStudent, 'GRP-MAX');
    }

    public function test_suspended_subscription_blocks_operations(): void
    {
        $basicPackage = SubscriptionPackage::where('tier', 'basic')->firstOrFail();

        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $basicPackage->id,
            'payment_status' => 'suspended',
            'starts_at' => now()->subMonth(),
            'suspended_at' => now(),
        ]);

        $this->expectException(SubscriptionLimitExceededException::class);
        $this->expectExceptionMessage('Tu suscripción docente se encuentra temporalmente suspendida por falta de pago.');

        $this->limitService->ensureCanCreateGroup($this->teacher);
    }

    public static function studentCaps(): array
    {
        return [['basic', 40], ['advanced', 120], ['pro', 500]];
    }

    public function test_the_old_plan_stops_granting_its_capacity_at_the_exact_end_of_the_period(): void
    {
        $this->freezeSecond();
        $package = SubscriptionPackage::where('tier', 'advanced')->sole();
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id, 'subscription_package_id' => $package->id,
            'payment_status' => 'paid', 'starts_at' => now()->subMonth(), 'expires_at' => now(),
        ]);
        $this->assertNull($this->limitService->resolveActivePackage($this->teacher));
    }

    public function test_the_paid_plan_counts_a_scheduled_and_an_open_exam_and_keeps_finished_records(): void
    {
        $package = SubscriptionPackage::where('tier', 'basic')->sole();
        $package->update(['max_active_exams' => 2]);
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id, 'subscription_package_id' => $package->id,
            'payment_status' => 'paid', 'starts_at' => now(), 'expires_at' => now()->addMonth(),
        ]);
        $create = fn (string $name, $start, $end, bool $published): Exam => Exam::create([
            'teacher_id' => $this->teacher->id, 'title' => $name, 'grading_scale' => '0-100',
            'starts_at' => $start, 'ends_at' => $end, 'is_published' => $published,
            'share_token' => bin2hex(random_bytes(12)), 'result_visibility_mode' => 'final_score',
        ]);
        $finished = $create('Concluido', now()->subDay(), now()->subSecond(), true);
        $open = $create('Vigente', now()->subHour(), now()->addHour(), true);
        $create('Programado', now()->addDay(), now()->addDays(2), true);
        $draft = $create('Borrador', now(), now()->addDay(), false);
        $this->assertSame(2, app(TeacherSubscriptionService::class)->getSubscriptionOverview($this->teacher)['examsCount']);
        try {
            $this->limitService->ensureCanPublishExam($this->teacher, $draft);
            $this->fail('Se admitió un tercer examen con cupo completo.');
        } catch (SubscriptionLimitExceededException $error) {
            $this->assertSame('exams', $error->getLimitType());
        }
        $open->update(['ends_at' => now()]);
        $this->limitService->ensureCanPublishExam($this->teacher, $draft);
        $this->assertSame(1, $this->limitService->assessPackageFit($this->teacher, $package)['quotas']['exams']['used']);
        $this->assertTrue($finished->fresh()->is_published);
        $this->assertTrue($open->fresh()->is_published);
    }

    #[DataProvider('studentCaps')]
    public function test_enrollment_and_reopening_use_the_same_per_group_capacity(string $tier, int $limit): void
    {
        $package = SubscriptionPackage::where('tier', $tier)->sole();
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id, 'subscription_package_id' => $package->id,
            'payment_status' => 'paid', 'starts_at' => now(), 'expires_at' => now()->addMonth(),
        ]);
        $group = Group::create(['teacher_id' => $this->teacher->id, 'name' => 'Grupo límite', 'access_folio' => 'GRPLIMIT']);
        $students = User::factory()->student()->count($limit + 1)->create();
        $group->students()->attach($students->take($limit - 1)->modelKeys(), ['joined_at' => now()]);
        $enrollment = app(GroupEnrollmentService::class);
        $enrollment->joinByFolio($students[$limit - 1], $group->access_folio);
        try {
            $enrollment->joinByFolio($students[$limit], $group->access_folio);
            $this->fail('Se aceptó la matrícula que excede el cupo.');
        } catch (SubscriptionLimitExceededException $error) {
            $this->assertSame('students', $error->getLimitType());
            $this->assertSame($limit, $error->getCurrentUsage());
        }

        $overview = app(TeacherSubscriptionService::class)->getSubscriptionOverview($this->teacher);
        $this->assertSame($limit, $overview['studentsPerGroup']);
        $this->assertSame($limit, $overview['groupOccupancy']->sole()->students_count);
        $enrollment->closeGroup($group);
        $enrollment->reopenGroup($group);
        $this->assertFalse($group->fresh()->is_closed);

        $enrollment->closeGroup($group);
        $group->students()->attach($students[$limit], ['joined_at' => now()]);
        try {
            $enrollment->reopenGroup($group);
            $this->fail('Se reabrió el grupo excedido.');
        } catch (SubscriptionLimitExceededException $error) {
            $this->assertSame($limit + 1, $error->getCurrentUsage());
        }
        $this->assertTrue($group->fresh()->is_closed);
        $this->assertSame($limit + 1, $group->students()->count());
    }

    public function test_closing_the_overfull_group_resolves_both_target_excesses_without_removing_students(): void
    {
        $target = SubscriptionPackage::where('tier', 'basic')->sole();
        $target->forceFill(['max_groups' => 1, 'max_concurrent_students' => 2]);
        $full = Group::create(['teacher_id' => $this->teacher->id, 'name' => '2B', 'access_folio' => 'PLAN2B']);
        $second = Group::create(['teacher_id' => $this->teacher->id, 'name' => '2A', 'access_folio' => 'PLAN2A']);
        $students = User::factory()->student()->count(3)->create();
        $full->students()->attach($students->modelKeys(), ['joined_at' => now()]);
        $second->students()->attach($students->take(2)->modelKeys(), ['joined_at' => now()]);

        $review = $this->limitService->assessPackageFit($this->teacher, $target);
        $this->assertFalse($review['compatible']);
        $this->assertCount(2, $review['issues']);
        $this->assertSame([$full->id], array_column($review['overfull_groups'], 'id'));
        $this->assertSame(route('groups.show', $full), $review['suggestions'][0]['url']);
        app(GroupEnrollmentService::class)->closeGroup($full);
        $review = $this->limitService->assessPackageFit($this->teacher, $target);
        $this->assertTrue($review['compatible']);
        $this->assertEmpty($review['overfull_groups']);
        $this->assertSame(3, $full->students()->count());
    }

    public function test_paid_ai_credits_reset_each_month_and_keep_the_original_activation_day(): void
    {
        $basicPackage = SubscriptionPackage::where('tier', 'basic')->firstOrFail();
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $basicPackage->id,
            'payment_status' => 'paid',
            'starts_at' => '2026-01-31 10:00:00',
            'expires_at' => '2027-01-31 10:00:00',
        ]);

        $this->travelTo(Carbon::parse('2026-02-28 09:59:59'));
        AiCreditUsage::create([
            'teacher_id' => $this->teacher->id,
            'credits_consumed' => 200,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher);
        $this->assertSame(0, $summary['remaining']);
        $this->assertSame('2026-02-28 10:00:00', $summary['next_reset_at']?->toDateTimeString());
        $this->assertThrows(
            fn () => $this->limitService->ensureCanConsumeAiCredits($this->teacher),
            SubscriptionLimitExceededException::class,
            'El próximo ciclo está previsto para el 28/02/2026.',
        );

        $this->travelTo(Carbon::parse('2026-02-28 10:00:00'));
        $this->limitService->ensureCanConsumeAiCredits($this->teacher);
        AiCreditUsage::create([
            'teacher_id' => $this->teacher->id,
            'credits_consumed' => 1,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $this->travelTo(Carbon::parse('2026-03-28 10:00:00'));
        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher);
        $this->assertSame(199, $summary['remaining']);
        $this->assertSame('2026-02-28 10:00:00', $summary['cycle_starts_at']?->toDateTimeString());
        $this->assertSame('2026-03-31 10:00:00', $summary['next_reset_at']?->toDateTimeString());

        $this->travelTo(Carbon::parse('2026-03-31 10:00:00'));
        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher);
        $this->assertSame(200, $summary['remaining']);
        $this->assertSame('2026-04-30 10:00:00', $summary['next_reset_at']?->toDateTimeString());
    }

    public function test_upgrading_keeps_ai_consumption_and_cancelling_removes_the_unfunded_next_cycle(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00'));
        $basicPackage = SubscriptionPackage::where('tier', 'basic')->firstOrFail();
        $advancedPackage = SubscriptionPackage::where('tier', 'advanced')->firstOrFail();
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $basicPackage->id,
            'payment_status' => 'paid',
            'starts_at' => '2026-02-25 10:00:00',
            'expires_at' => '2026-03-25 10:00:00',
            'auto_renew' => true,
            'card_brand' => 'Visa',
            'card_last4' => '4242',
        ]);
        AiCreditUsage::create([
            'teacher_id' => $this->teacher->id,
            'credits_consumed' => 35,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $subscriptions = app(TeacherSubscriptionService::class);
        $subscriptions->upgradePackage($this->teacher, $advancedPackage, null, null);
        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher->fresh());
        $this->assertSame(565, $summary['remaining']);
        $this->assertSame('2026-02-25 10:00:00', $summary['cycle_starts_at']?->toDateTimeString());
        $this->assertSame('2026-03-25 10:00:00', $summary['next_reset_at']?->toDateTimeString());

        $subscriptions->cancelRenewal($this->teacher->fresh(), null, null);
        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher->fresh());
        $this->assertSame(565, $summary['remaining']);
        $this->assertSame('2026-03-25 10:00:00', $summary['cycle_ends_at']?->toDateTimeString());
        $this->assertNull($summary['next_reset_at']);
        $this->assertThrows(
            fn () => $this->limitService->ensureCanConsumeAiCredits($this->teacher->fresh(), 566),
            SubscriptionLimitExceededException::class,
            'Consulta las opciones de tu plan en Suscripción.',
        );
    }

    public function test_trial_overview_and_validation_keep_used_allowances_after_records_are_removed(): void
    {
        $this->teacher->forceFill([
            'trial_group_used_at' => now()->subMonth(),
            'legacy_exam_record' => true,
        ])->save();

        $overview = app(TeacherSubscriptionService::class)->getSubscriptionOverview($this->teacher);
        $this->assertSame(1, $overview['quotaMetrics']['groups']['used']);
        $this->assertSame(1, $overview['quotaMetrics']['exams']['used']);
        $this->assertThrows(fn () => $this->limitService->ensureCanCreateGroup($this->teacher), SubscriptionLimitExceededException::class);
        $this->assertThrows(fn () => $this->limitService->ensureCanCreateExam($this->teacher), SubscriptionLimitExceededException::class);
    }

    public function test_unlimited_ai_reports_consumption_since_activation_without_a_monthly_reset(): void
    {
        $this->travelTo(Carbon::parse('2026-02-26 10:00:00'));
        $proPackage = SubscriptionPackage::where('tier', 'pro')->firstOrFail();
        TeacherSubscription::create([
            'teacher_id' => $this->teacher->id,
            'subscription_package_id' => $proPackage->id,
            'payment_status' => 'paid',
            'starts_at' => '2026-02-25 10:00:00',
            'expires_at' => '2027-02-25 10:00:00',
        ]);
        AiCreditUsage::create([
            'teacher_id' => $this->teacher->id,
            'credits_consumed' => 35,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $this->travelTo(Carbon::parse('2026-04-26 10:00:00'));
        $summary = $this->limitService->getAiCreditQuotaSummary($this->teacher);
        $this->assertSame(35, $summary['used']);
        $this->assertTrue($summary['is_unlimited']);
        $this->assertNull($summary['cycle_starts_at']);
        $this->assertNull($summary['next_reset_at']);
    }
}
