<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AiCreditPurchaseAndPackagesTest.php
 * Ubicación:      tests/Feature/AiCreditPurchaseAndPackagesTest.php
 * Requerimiento:  RF-IAR-008, RF-IAR-009, RF-ADM-008, RF-ADM-009, RF-ADM-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Verifica la compra de créditos de IA aparte del paquete, su
 *                 uso después de la cuota del ciclo, los abonos por ciclo que
 *                 consulta el superadministrador y la modificación del precio y
 *                 las capacidades de los paquetes (DE-03, acuerdos del 07/12/2026).
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\AiCreditPurchase;
use App\Models\AiCreditUsage;
use App\Models\AuditLog;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionPackage;
use App\Models\TeacherSubscription;
use App\Models\TeacherVerification;
use App\Models\User;
use App\Services\SubscriptionLimitService;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiCreditPurchaseAndPackagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
        $this->seed(SubscriptionPackageSeeder::class);
    }

    /**
     * Un docente Básico compra créditos; el pago rechazado no abona nada.
     *
     * @return void
     */
    public function test_basic_teacher_buys_credits_and_declined_card_adds_nothing(): void
    {
        $teacher = $this->subscribedTeacher('basic');

        $this->actingAs($teacher)->get(route('teacher.ai-credits.purchase'))->assertOk()->assertSee('100 créditos');

        $this->actingAs($teacher)->post(route('teacher.ai-credits.purchase.store'), $this->card('4000000000000002', 1))
            ->assertSessionHasErrors('card_number');
        $this->assertSame(0, AiCreditPurchase::count());
        $this->assertSame(PaymentTransaction::STATUS_FAILED, PaymentTransaction::where('teacher_id', $teacher->id)->value('status'));

        $this->actingAs($teacher)->post(route('teacher.ai-credits.purchase.store'), $this->card('4242424242424242', 2))
            ->assertRedirect(route('teacher.ai-credits.index'));

        $purchase = AiCreditPurchase::sole();
        $this->assertSame(200, $purchase->credits);
        $this->assertSame('198.00', $purchase->amount);
        $this->assertSame(PaymentTransaction::CONCEPT_AI_CREDITS, $purchase->paymentTransaction->concept);

        $summary = app(SubscriptionLimitService::class)->getAiCreditQuotaSummary($teacher->fresh());
        $this->assertSame(400, $summary['remaining']);
        $this->assertSame(200, $summary['purchased_remaining']);
    }

    /**
     * La prueba gratuita y el plan Pro no compran créditos.
     *
     * @return void
     */
    public function test_free_trial_and_pro_cannot_buy_credits(): void
    {
        $free = User::factory()->teacher()->create();
        $this->actingAs($free)->get(route('teacher.ai-credits.purchase'))->assertRedirect(route('teacher.ai-credits.index'));

        $pro = $this->subscribedTeacher('pro');
        $this->actingAs($pro)->post(route('teacher.ai-credits.purchase.store'), $this->card('4242424242424242', 1))
            ->assertSessionHasErrors('packs');
        $this->assertSame(0, AiCreditPurchase::count());
    }

    /**
     * Agotada la cuota del ciclo, el consumo sale de los créditos comprados.
     *
     * @return void
     */
    public function test_purchased_credits_are_used_after_the_cycle_quota(): void
    {
        $teacher = $this->subscribedTeacher('basic');
        SubscriptionPackage::where('tier', 'basic')->update(['ai_requests_limit' => 1]);
        AiCreditPurchase::create(['teacher_id' => $teacher->id, 'credits' => 100, 'credits_remaining' => 100, 'amount' => '99.00']);
        $limits = app(SubscriptionLimitService::class);

        AiCreditUsage::create(['teacher_id' => $teacher->id, 'credits_consumed' => 1, 'status' => AiCreditUsage::STATUS_CONSUMED]);
        $limits->consumePurchasedCreditIfCycleExhausted($teacher->fresh());
        $this->assertSame(100, AiCreditPurchase::sole()->credits_remaining);

        AiCreditUsage::create(['teacher_id' => $teacher->id, 'credits_consumed' => 1, 'status' => AiCreditUsage::STATUS_CONSUMED]);
        $limits->consumePurchasedCreditIfCycleExhausted($teacher->fresh());
        $this->assertSame(99, AiCreditPurchase::sole()->credits_remaining);
        $this->assertSame(99, $limits->getAiCreditQuotaSummary($teacher->fresh())['remaining']);
    }

    /**
     * El superadministrador ve los abonos por ciclo sin acumulación y las compras.
     *
     * @return void
     */
    public function test_super_admin_sees_cycle_credits_and_purchases(): void
    {
        $teacher = $this->subscribedTeacher('advanced', 40);
        AiCreditPurchase::create(['teacher_id' => $teacher->id, 'credits' => 100, 'credits_remaining' => 40, 'amount' => '99.00']);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->get(route('admin.operations.teacher', $teacher))
            ->assertOk()
            ->assertSee('Renovaciones de créditos por ciclo')
            ->assertSee('Abono 600 créditos')
            ->assertSee('No utilizados sin acumular: 600')
            ->assertSee('Compras de créditos')
            ->assertSee('100 créditos · Saldo 40');
    }

    /**
     * El superadministrador cambia precio y capacidades con bitácora; un docente no puede.
     *
     * @return void
     */
    public function test_super_admin_updates_package_price_and_limits(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $basic = SubscriptionPackage::where('tier', 'basic')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.packages.index'))->assertOk()->assertSee('Paquetes docentes');
        $this->actingAs($admin)->put(route('admin.packages.update', $basic), [
            'monthly_price' => '349.50', 'max_groups' => '4', 'max_questions' => '', 'max_concurrent_students' => '45',
            'max_active_exams' => '6', 'ai_requests_limit' => '250',
        ])->assertRedirect(route('admin.packages.index'));

        $basic->refresh();
        $this->assertSame('349.50', $basic->monthly_price);
        $this->assertSame(4, (int) $basic->max_groups);
        $this->assertNull($basic->max_questions);
        $this->assertTrue(AuditLog::where('action', 'admin.package_updated')->where('auditable_id', $basic->id)->exists());

        $this->actingAs($admin)->from(route('admin.packages.index'))->put(route('admin.packages.update', $basic), [
            'monthly_price' => '', 'max_concurrent_students' => '0',
        ])->assertSessionHasErrors([
            'monthly_price' => 'El campo precio mensual es obligatorio',
            'max_concurrent_students' => 'El campo alumnos por grupo debe ser mayor o igual que 1',
        ]);

        $teacher = User::factory()->teacher()->create();
        $this->actingAs($teacher)->put(route('admin.packages.update', $basic), ['monthly_price' => '1'])->assertForbidden();
    }

    private function subscribedTeacher(string $tier, int $startedDaysAgo = 5): User
    {
        $teacher = User::factory()->teacher()->create();
        TeacherVerification::create([
            'user_id' => $teacher->id,
            'status' => TeacherVerification::STATUS_APPROVED,
            'verification_method' => TeacherVerification::METHOD_DOCUMENT_REVIEW,
            'institution_name' => 'Universidad Nacional Autónoma de México',
            'educational_level' => 'superior',
            'is_institutional_email' => true,
            'submitted_at' => now()->subHour(),
            'reviewed_at' => now(),
            'plan_onboarding_completed_at' => now(),
        ]);
        TeacherSubscription::create([
            'teacher_id' => $teacher->id,
            'subscription_package_id' => SubscriptionPackage::where('tier', $tier)->firstOrFail()->id,
            'payment_status' => 'paid',
            'starts_at' => now()->subDays($startedDaysAgo),
            'expires_at' => now()->addDays(25),
            'auto_renew' => false,
        ]);

        return $teacher->fresh();
    }

    /**
     * @return array<string, string|int>
     */
    private function card(string $number, int $packs): array
    {
        return [
            'packs' => $packs,
            'card_holder_name' => 'Elena Morales Vega',
            'card_number' => $number,
            'card_expiry' => '12/30',
            'card_cvv' => '123',
        ];
    }
}
