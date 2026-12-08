<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SubscriptionRenewalTest.php
 * Ubicación:      tests/Feature/SubscriptionRenewalTest.php
 * Requerimiento:  RF-SUS-002, 003, 005, 006, 011, 012, 013, 014 (ACT-WEB-023,
 *                 024, 025; BD01-2026-034 y 035)
 * Autor:          Meneses Mendoza Elizabeth
 * Versión:        1.0.0
 * Fecha Creación: 22/11/2026
 * Descripción:    Suscripción domiciliada con tarjeta, renovación mensual con
 *                 reintentos de 3 días, cancelación de la renovación,
 *                 actualización a nivel superior sin cobro inmediato y
 *                 concepto de cada operación en el historial.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\AiCreditUsage;
use App\Models\Group;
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

class SubscriptionRenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
        $this->seed(SubscriptionPackageSeeder::class);
    }

    public function test_card_checkout_with_authorization_stores_masked_card_and_next_charge_date(): void
    {
        $teacher = $this->verifiedTeacher();

        $this->actingAs($teacher)->post(route('teacher.subscription.pay', $this->package('basic')), $this->cardPayload('4242424242424242'));

        $subscription = TeacherSubscription::where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertTrue($subscription->renewsAutomatically());
        $this->assertSame('4242', $subscription->card_last4);
        $this->assertSame(PaymentTransaction::CONCEPT_SUBSCRIPTION, PaymentTransaction::where('teacher_id', $teacher->id)->value('concept'));

        $this->actingAs($teacher->fresh())
            ->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertSee('•••• 4242', false)
            ->assertSee($subscription->expires_at->format('d/m/Y'))
            ->assertSee('Cancelar renovación')
            ->assertSee('Contratación');
    }

    public function test_spei_checkout_does_not_renew_automatically(): void
    {
        $teacher = $this->verifiedTeacher();

        $this->actingAs($teacher)->post(route('teacher.subscription.pay', $this->package('basic')), [
            'payment_method' => 'spei',
            'spei_sender_bank' => 'BBVA México',
            'spei_account_holder' => 'Elena Morales Vega',
        ]);

        $subscription = TeacherSubscription::where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertFalse($subscription->renewsAutomatically());
        $this->assertNull($subscription->nextChargeAt());
    }

    public function test_ai_quota_shows_used_and_available_credits_with_the_replenishment_time(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(11, 0));

        $subscription = $this->subscription('4242', now()->addDays(32));
        $subscription->update(['starts_at' => now()->subDay()->setTime(9, 15)]);
        $teacher = $subscription->teacher;
        $limit = (int) $subscription->subscriptionPackage->ai_requests_limit;

        AiCreditUsage::create([
            'teacher_id' => $teacher->id,
            'credits_consumed' => $limit - 1,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $this->actingAs($teacher)->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertSeeText(($limit - 1)." de {$limit} créditos usados en este ciclo")
            ->assertSeeText('1 crédito disponible')
            ->assertSeeText('Cerca del límite.')
            ->assertSeeText('Próxima reposición si tu plan sigue activo: 23/12/2026 a las 09:15.');

        AiCreditUsage::create([
            'teacher_id' => $teacher->id,
            'credits_consumed' => 1,
            'status' => AiCreditUsage::STATUS_CONSUMED,
        ]);

        $this->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertSeeText('0 créditos disponibles')
            ->assertSeeText('Has alcanzado el límite.')
            ->assertDontSeeText('Cerca del límite.');
    }

    public function test_due_subscription_is_renewed_with_the_stored_card(): void
    {
        $subscription = $this->subscription('4242', now()->subHour());

        $this->artisan('subscriptions:renew')->assertSuccessful();

        $subscription->refresh();
        $this->assertSame('paid', $subscription->payment_status);
        $this->assertTrue($subscription->expires_at->isFuture());
        $this->assertDatabaseHas('acs_payment_transactions', [
            'teacher_subscription_id' => $subscription->id,
            'concept' => PaymentTransaction::CONCEPT_RENEWAL,
            'status' => PaymentTransaction::STATUS_PAID,
        ]);
    }

    public function test_rejected_renewal_keeps_the_plan_for_three_days_and_ends_on_the_third_failure(): void
    {
        $subscription = $this->subscription('0002', now()->subHour());
        $teacher = $subscription->teacher;
        $limits = app(SubscriptionLimitService::class);

        $this->artisan('subscriptions:renew');
        $subscription->refresh();
        $this->assertSame('overdue', $subscription->payment_status);
        $this->assertNotNull($limits->resolveActivePackage($teacher->fresh()));

        // Mismo día: no se vuelve a cobrar
        $this->artisan('subscriptions:renew');
        $this->assertSame(1, PaymentTransaction::where('teacher_subscription_id', $subscription->id)->count());

        $this->travel(1)->days();
        $this->artisan('subscriptions:renew');
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew');

        $subscription->refresh();
        $this->assertSame(3, $subscription->renewal_attempts);
        $this->assertFalse($subscription->auto_renew);
        $this->assertNull($limits->resolveActivePackage($teacher->fresh()));
        $this->assertSame(3, PaymentTransaction::where('teacher_subscription_id', $subscription->id)->where('status', 'failed')->count());
    }

    public function test_cancelled_renewal_stops_charges_but_keeps_the_plan_until_it_expires(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(10));
        $teacher = $subscription->teacher;

        $this->actingAs($teacher)
            ->post(route('teacher.subscription.cancel-renewal'))
            ->assertRedirect(route('teacher.subscription.index'))
            ->assertSessionHas('status');

        $subscription->refresh();
        $this->assertNotNull($subscription->cancelled_at);
        $this->assertNull($subscription->nextChargeAt());
        $this->assertNotNull(app(SubscriptionLimitService::class)->resolveActivePackage($teacher->fresh()));

        $this->travel(11)->days();
        $this->artisan('subscriptions:renew');
        $this->assertSame(0, PaymentTransaction::where('teacher_subscription_id', $subscription->id)->count());
        $this->assertNull(app(SubscriptionLimitService::class)->resolveActivePackage($teacher->fresh()));
    }

    public function test_pending_and_rejected_renewal_show_accurate_actions_until_cancellation(): void
    {
        $subscription = $this->subscription('0002', now()->subHour());
        $teacher = $subscription->teacher;
        $checkout = route('teacher.subscription.checkout', $this->package('basic'));

        $this->actingAs($teacher->fresh())->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertViewHas('isAwaitingRenewal', true)
            ->assertViewHas('canCheckout', false)
            ->assertViewHas('canCancelRenewal', true);
        $this->actingAs($teacher->fresh())->get($checkout)
            ->assertRedirect(route('teacher.subscription.index'))
            ->assertSessionHasErrors('subscription');

        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->actingAs($teacher->fresh())->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertViewHas('isInGracePeriod', true)
            ->assertViewHas('nextChargeAt', static fn ($value): bool => $value === null)
            ->assertViewHas('canUpgrade', true);

        $this->actingAs($teacher->fresh())->post(route('teacher.subscription.cancel-renewal'))
            ->assertRedirect(route('teacher.subscription.index'))
            ->assertSessionHas('status', 'Cancelaste la renovación. Terminó el acceso a tu plan de pago y se detuvieron los reintentos de cobro.');
        $this->actingAs($teacher->fresh())->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertViewHas('isExpiredSubscription', true)
            ->assertViewHas('canCheckout', true)
            ->assertViewHas('canCancelRenewal', false);
    }

    public function test_suspended_subscription_can_retry_checkout_and_is_restored_only_by_an_approved_payment(): void
    {
        $subscription = $this->subscription('4242', now()->addDay());
        $subscription->update(['payment_status' => 'suspended', 'suspended_at' => now()]);
        $teacher = $subscription->teacher;
        $teacher->teacherVerification()->firstOrFail()->forceFill([
            'plan_onboarding_completed_at' => now(),
        ])->save();
        $package = $this->package('basic');
        $checkout = route('teacher.subscription.checkout', $package);

        $this->actingAs($teacher->fresh())->get(route('teacher.subscription.index'))
            ->assertOk()
            ->assertSeeText('Tienes 0 créditos de IA disponibles.')
            ->assertViewHas('isSuspendedSubscription', true)
            ->assertViewHas('canCheckout', true);
        $this->actingAs($teacher->fresh())->get($checkout)->assertOk();

        $this->actingAs($teacher->fresh())->from($checkout)
            ->post(route('teacher.subscription.pay', $package), $this->cardPayload('4000000000000002'))
            ->assertRedirect($checkout)
            ->assertSessionHasErrors('payment_gateway');
        $this->assertSame('suspended', $subscription->fresh()->payment_status);

        $this->actingAs($teacher->fresh())
            ->post(route('teacher.subscription.pay', $package), $this->cardPayload('4242424242424242'))
            ->assertRedirect(route('teacher.subscription.index'))
            ->assertSessionHas('status');
        $subscription->refresh();
        $this->assertSame('paid', $subscription->payment_status);
        $this->assertNull($subscription->suspended_at);

        $this->actingAs($teacher->fresh())
            ->post(route('teacher.subscription.pay', $package), $this->cardPayload('4242424242424242'))
            ->assertRedirect(route('teacher.subscription.index'))
            ->assertSessionHasErrors('subscription');
        $this->assertDatabaseCount('acs_payment_transactions', 2);
    }

    public function test_upgrade_enables_the_higher_level_immediately_without_charging(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(10));
        $teacher = $subscription->teacher;
        $advanced = $this->package('advanced');

        $this->actingAs($teacher)
            ->post(route('teacher.subscription.upgrade', $advanced))
            ->assertSessionHasNoErrors();

        $this->assertSame($advanced->id, app(SubscriptionLimitService::class)->resolveActivePackage($teacher->fresh())?->id);
        $this->assertDatabaseHas('acs_payment_transactions', [
            'teacher_subscription_id' => $subscription->id,
            'concept' => PaymentTransaction::CONCEPT_UPGRADE,
            'status' => PaymentTransaction::STATUS_NO_CHARGE,
            'amount' => '0.00',
        ]);
        // La siguiente renovación cobra el nuevo precio (RF-SUS-012)
        $this->assertSame($advanced->id, $subscription->fresh()->subscription_package_id);
        $this->actingAs($teacher->fresh())->get(route('teacher.subscription.index'))->assertSee('Actualización de nivel');
    }

    public function test_downgrade_and_new_checkout_are_rejected_while_the_plan_is_active(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(10), 'advanced');
        $teacher = $subscription->teacher;

        $this->actingAs($teacher)
            ->post(route('teacher.subscription.upgrade', $this->package('basic')))
            ->assertSessionHasErrors('subscription');

        $this->actingAs($teacher)
            ->get(route('teacher.subscription.checkout', $this->package('pro')))
            ->assertRedirect(route('teacher.subscription.index'));

        $this->assertSame($this->package('advanced')->id, $subscription->fresh()->subscription_package_id);
    }

    public function test_a_renewal_paid_today_does_not_block_a_later_due_charge(): void
    {
        $subscription = $this->subscription('4242', now()->subHour());
        $this->artisan('subscriptions:renew');

        // Vuelve a vencer el mismo día con una tarjeta sin fondos: debe intentarse el cobro
        $subscription->refresh()->update(['card_last4' => '0002', 'expires_at' => now()->subMinute()]);
        $this->artisan('subscriptions:renew');

        $this->assertSame('overdue', $subscription->fresh()->payment_status);
        $this->assertSame(1, PaymentTransaction::where('teacher_subscription_id', $subscription->id)->where('status', 'failed')->count());
    }

    public function test_upgrade_is_rejected_when_the_renewal_is_cancelled(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(10));
        $subscription->update(['auto_renew' => false, 'cancelled_at' => now()]);

        $this->actingAs($subscription->teacher)
            ->post(route('teacher.subscription.upgrade', $this->package('pro')))
            ->assertSessionHasErrors('subscription');

        $this->assertSame($this->package('basic')->id, $subscription->fresh()->subscription_package_id);
        $this->actingAs($subscription->teacher)->get(route('teacher.subscription.index'))->assertSee('Disponible al terminar tu periodo');
    }

    public function test_replacing_the_card_preserves_the_period_and_charges_the_new_card_at_renewal(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(8));
        $teacher = $subscription->teacher;
        $before = $subscription->only(['starts_at', 'expires_at', 'subscription_package_id']);
        $this->actingAs($teacher)->get(route('teacher.subscription.card.edit'))
            ->assertOk()->assertSee('Cambiar tarjeta')->assertSee('•••• 4242', false);

        $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
            'card_context' => $subscription->renewalCardContext(),
        ])->assertRedirect(route('teacher.subscription.index'))->assertSessionHasNoErrors();

        $subscription->refresh();
        $this->assertEquals($before, $subscription->only(array_keys($before)));
        $this->assertSame('4444', $subscription->card_last4);
        $this->assertNotEmpty($subscription->card_reference);
        $this->assertArrayNotHasKey('card_reference', $subscription->toArray());
        $this->assertDatabaseCount('acs_payment_transactions', 0);
        $audit = AuditLog::where('action', 'subscription.renewal_card_authorized')->sole();
        $this->assertSame('4242', $audit->old_values['card_last4']);
        $this->assertSame('4444', $audit->new_values['card_last4']);
        $this->assertStringNotContainsString('5555555555554444', $audit->toJson());
        $this->assertStringNotContainsString($subscription->card_reference, $audit->toJson());

        $this->travel(9)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $charge = PaymentTransaction::sole();
        $this->assertSame('paid', $charge->status);
        $this->assertSame('4444', $charge->card_last4);
        $this->assertEquals(299, $charge->amount);
    }

    public function test_declined_replacement_and_missing_consent_leave_the_previous_authorization_in_place(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(8));
        $initial = $subscription->refresh()->getRawOriginal();
        $payload = $this->cardPayload('4000000000000002') + ['card_context' => $subscription->renewalCardContext()];
        $this->actingAs($subscription->teacher)->from(route('teacher.subscription.card.edit'))
            ->put(route('teacher.subscription.card.update'), $payload)
            ->assertRedirect(route('teacher.subscription.card.edit'))->assertSessionHasErrors('payment_gateway')
            ->assertSessionMissing('_old_input.card_number')->assertSessionMissing('_old_input.card_cvv');

        $payload['authorize_recurring'] = '0';
        $this->put(route('teacher.subscription.card.update'), $payload)->assertSessionHasErrors('authorize_recurring');
        $this->assertEquals($initial, $subscription->fresh()->getRawOriginal());
        $this->assertDatabaseCount('acs_payment_transactions', 0);
    }

    public function test_explicit_authorization_after_spei_or_cancellation_is_distinct_from_updating_a_stale_form(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(8));
        $teacher = $subscription->teacher;
        $stale = $subscription->renewalCardContext();
        $this->actingAs($teacher)->post(route('teacher.subscription.cancel-renewal'))->assertSessionHasNoErrors();
        $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
            'card_context' => $stale,
        ])->assertSessionHasErrors('subscription');
        $this->assertFalse($subscription->fresh()->renewsAutomatically());
        $this->get(route('teacher.subscription.index'))->assertSee('Sin cobro automático')->assertSee('Autorizar tarjeta');
        $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
            'card_context' => $subscription->fresh()->renewalCardContext(),
        ])->assertSessionHasNoErrors();
        $this->assertTrue($subscription->fresh()->renewsAutomatically());

        $teacher = $this->verifiedTeacher();
        $this->actingAs($teacher)->post(route('teacher.subscription.pay', $this->package('basic')), [
            'payment_method' => 'spei', 'spei_sender_bank' => 'Banorte', 'spei_account_holder' => 'Elena Morales Vega',
        ])->assertSessionHasNoErrors();
        $spei = $teacher->fresh()->subscription;
        $this->assertFalse($spei->renewsAutomatically());
        $this->get(route('teacher.subscription.index'))->assertSee('Autorizar tarjeta');
        $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
            'card_context' => $spei->renewalCardContext(),
        ])->assertSessionHasNoErrors();
        $this->assertTrue($spei->fresh()->renewsAutomatically());
        $this->assertSame('spei', PaymentTransaction::sole()->payment_method);
    }

    public function test_authorization_during_a_declined_renewal_only_charges_on_the_next_attempt(): void
    {
        $subscription = $this->subscription('0002', now()->subMinute());
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $subscription->refresh();
        $this->assertTrue($subscription->isInRenewalGracePeriod());
        $this->actingAs($subscription->teacher)->get(route('teacher.subscription.index'))
            ->assertOk()->assertSee('Próximo intento de cobro')->assertSee('Cambiar tarjeta');
        $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
            'card_context' => $subscription->renewalCardContext(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $subscription->fresh()->renewal_attempts);
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertDatabaseCount('acs_payment_transactions', 1);
        $this->travel(1)->day();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertDatabaseCount('acs_payment_transactions', 2);
        $this->assertDatabaseHas('acs_payment_transactions', ['card_last4' => '4444', 'status' => 'paid']);
    }

    public function test_card_change_preserves_the_scheduled_lower_price_before_the_cutoff_and_during_retries(): void
    {
        foreach (['4242', '0002'] as $last4) {
            $subscription = $this->subscription($last4, now()->addDay(), 'advanced');
            $teacher = $subscription->teacher;
            $basic = $this->package('basic');
            $this->actingAs($teacher)->post(route('teacher.subscription.schedule-change', $basic), [
                'monthly_price' => $basic->monthly_price,
                'effective_at' => $subscription->expires_at->getTimestamp(),
                'confirm_change' => '1',
            ])->assertSessionHasNoErrors();

            $retry = $last4 === '0002';
            if ($retry) {
                $this->travel(25)->hours();
                $this->artisan('subscriptions:renew')->assertSuccessful();
                $this->assertTrue($subscription->fresh()->isInRenewalGracePeriod());
            }
            $subscription->refresh();
            $this->actingAs($teacher->fresh())->get(route('teacher.subscription.card.edit'))
                ->assertOk()->assertSee('$299.00 MXN');
            $this->put(route('teacher.subscription.card.update'), $this->cardPayload('5555555555554444') + [
                'card_context' => $subscription->renewalCardContext(),
            ])->assertSessionHasNoErrors();
            $subscription->refresh();
            $this->assertSame($basic->id, $subscription->scheduled_package_id);
            $this->assertSame(TeacherSubscription::CHANGE_SCHEDULED, $subscription->plan_change_status);
            $this->assertSame($this->package('advanced')->id, $subscription->subscription_package_id);
            $this->travel(25)->hours();
            $this->artisan('subscriptions:renew')->assertSuccessful();
            $this->artisan('subscriptions:renew')->assertSuccessful();
            $approved = PaymentTransaction::where('teacher_subscription_id', $subscription->id)
                ->where('status', 'paid')->sole();
            $this->assertEquals(299, $approved->amount);
            $this->assertSame('4444', $approved->card_last4);
            $this->assertSame($basic->id, $approved->subscription_package_id);
            $this->assertSame($basic->id, $subscription->fresh()->subscription_package_id);
        }
    }

    public function test_tokenized_renewal_requires_a_valid_authorization_reference(): void
    {
        $teacher = $this->verifiedTeacher();
        $this->actingAs($teacher)->post(route('teacher.subscription.pay', $this->package('basic')), $this->cardPayload('4242424242424242'))
            ->assertSessionHasNoErrors();
        $subscription = $teacher->fresh()->subscription;
        $this->assertNotEmpty($subscription->card_reference);
        $this->assertStringNotContainsString('4242424242424242', $subscription->card_reference);
        $subscription->update(['card_reference' => 'referencia-invalida', 'expires_at' => now()->subMinute()]);
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertDatabaseHas('acs_payment_transactions', [
            'teacher_subscription_id' => $subscription->id, 'concept' => PaymentTransaction::CONCEPT_RENEWAL,
            'status' => 'failed', 'failure_code' => 'invalid_card_reference',
        ]);
    }

    public function test_scheduled_reduction_changes_the_package_only_after_one_approved_charge(): void
    {
        $subscription = $this->subscription('4242', now()->addDay(), 'advanced');
        $basic = $this->package('basic');
        $this->actingAs($subscription->teacher)->get(route('teacher.subscription.change', $basic))
            ->assertOk()->assertSeeText('Programar reducción')->assertSeeText('299.00');
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->assertEquals('scheduled', $subscription->fresh()->plan_change_status);
        $this->assertSame($this->package('advanced')->id, $subscription->fresh()->subscription_package_id);
        $this->assertDatabaseCount('acs_payment_transactions', 0);

        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertSame($basic->id, $subscription->fresh()->subscription_package_id);
        $this->assertNull($subscription->fresh()->plan_change_status);
        $this->assertDatabaseCount('acs_payment_transactions', 1);
        $this->assertDatabaseHas('acs_payment_transactions', [
            'teacher_subscription_id' => $subscription->id, 'amount' => '299.00', 'concept' => 'renewal', 'status' => 'paid',
        ]);
    }

    public function test_excess_blocks_scheduling_and_is_recalculated_after_closing_the_chosen_group(): void
    {
        $subscription = $this->subscription('4242', now()->addDays(2), 'advanced');
        $groups = $this->createFourGroups($subscription->teacher);
        $student = User::factory()->create();
        $groups[3]->students()->attach($student, ['joined_at' => now()]);
        $this->actingAs($subscription->teacher)->get(route('teacher.subscription.change', $this->package('basic')))
            ->assertOk()->assertSeeText('Tienes 4 grupos activos.')->assertSeeText('Ver ajustes sugeridos');
        $this->scheduleBasic($subscription)->assertSessionHasErrors('subscription');
        $this->assertNull($subscription->fresh()->scheduled_package_id);

        $groups[3]->update(['is_closed' => true]);
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->assertEquals($this->package('basic')->id, $subscription->fresh()->scheduled_package_id);
        $this->assertTrue($groups[3]->students()->whereKey($student->id)->exists());
    }

    public function test_excess_at_cutoff_stops_every_charge_and_repurchase_revalidates_before_payment(): void
    {
        $subscription = $this->subscription('4242', now()->addDay(), 'advanced');
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $groups = $this->createFourGroups($subscription->teacher);
        $this->mock(\App\Contracts\PaymentGatewayContract::class, function ($mock): void {
            $mock->shouldNotReceive('chargeStoredCard');
            $mock->shouldNotReceive('process');
        });
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertFalse($subscription->fresh()->auto_renew);
        $this->assertEquals('blocked', $subscription->fresh()->plan_change_status);

        $this->actingAs($subscription->teacher->fresh())->get(route('teacher.subscription.checkout', $this->package('basic')))
            ->assertOk()->assertSeeText('Ajustes necesarios')->assertDontSee('name="card_number"', false)
            ->assertDontSee('acodeSubscriptionPayment', false)->assertDontSee('isSubmitting', false);
        $this->post(route('teacher.subscription.pay', $this->package('basic')), $this->cardPayload('4242424242424242'))
            ->assertSessionHasErrors('subscription');
        foreach ($groups as $group) {
            $this->assertFalse($group->fresh()->is_closed);
        }
        $this->assertDatabaseCount('acs_payment_transactions', 0);
    }

    public function test_spei_requires_a_new_payment_to_activate_the_lower_plan(): void
    {
        $subscription = $this->subscription('4242', now()->addDay(), 'advanced');
        $subscription->update(['auto_renew' => false, 'card_last4' => null]);
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertEquals('awaiting_payment', $subscription->fresh()->plan_change_status);
        $this->assertSame($this->package('advanced')->id, $subscription->fresh()->subscription_package_id);
        $this->assertDatabaseCount('acs_payment_transactions', 0);

        $this->actingAs($subscription->teacher->fresh())->post(route('teacher.subscription.pay', $this->package('basic')), [
            'payment_method' => 'spei', 'spei_sender_bank' => 'BBVA México', 'spei_account_holder' => 'Elena Morales Vega',
        ])->assertSessionHasNoErrors();
        $this->assertNull($subscription->fresh()->plan_change_status);
        $this->assertFalse($subscription->fresh()->auto_renew);
        $this->assertDatabaseHas('acs_payment_transactions', [
            'teacher_subscription_id' => $subscription->id,
            'amount' => '299.00',
            'payment_method' => 'spei',
        ]);
    }

    public function test_teacher_can_expressly_keep_the_higher_renewal_or_stop_renewal_even_after_exceeding_capacity(): void
    {
        $a = $this->subscription('4242', now()->addDay(), 'advanced');
        $b = $this->subscription('4242', now()->addDay(), 'advanced');
        $this->scheduleBasic($a)->assertSessionHasNoErrors();
        $this->scheduleBasic($b)->assertSessionHasNoErrors();
        $this->createFourGroups($b->teacher);
        $this->actingAs($a->teacher)->delete(route('teacher.subscription.cancel-change', $this->package('basic')), [
            'effective_at' => $a->expires_at->timestamp,
        ])->assertSessionHasNoErrors();
        $this->actingAs($b->teacher)->post(route('teacher.subscription.cancel-renewal'))->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->plan_change_status);
        $this->assertNull($b->fresh()->plan_change_status);
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertDatabaseCount('acs_payment_transactions', 1);
        $this->assertDatabaseHas('acs_payment_transactions', ['teacher_subscription_id' => $a->id, 'amount' => '599.00']);
    }

    public function test_rejected_target_payment_preserves_current_level_until_an_approved_retry(): void
    {
        $subscription = $this->subscription('0002', now()->addDay(), 'advanced');
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertSame($this->package('advanced')->id, $subscription->fresh()->subscription_package_id);
        $this->assertDatabaseCount('acs_payment_transactions', 1);
        $this->assertDatabaseHas('acs_payment_transactions', ['amount' => 299, 'status' => 'failed']);
        $subscription->update(['card_last4' => '4242']);
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertSame($this->package('basic')->id, $subscription->fresh()->subscription_package_id);
        $this->assertDatabaseCount('acs_payment_transactions', 2);
        $this->assertDatabaseHas('acs_payment_transactions', ['amount' => 299, 'status' => 'paid']);
    }

    public function test_minute_scan_only_runs_scheduled_cutoffs_and_leaves_retries_for_the_daily_command(): void
    {
        $scheduled = $this->subscription('0002', now()->addDay(), 'advanced');
        $ordinary = $this->subscription('4242', now()->addDay());
        $this->scheduleBasic($scheduled)->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew --scheduled')->assertSuccessful();
        $this->assertEquals(1, $scheduled->fresh()->renewal_attempts);
        $this->assertDatabaseMissing('acs_payment_transactions', ['teacher_subscription_id' => $ordinary->id]);
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew --scheduled')->assertSuccessful();
        $this->assertDatabaseCount('acs_payment_transactions', 1);
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertDatabaseCount('acs_payment_transactions', 3);
    }

    public function test_updated_price_or_stale_quote_requires_a_fresh_decision(): void
    {
        $subscription = $this->subscription('4242', now()->addDay(), 'advanced');
        $this->scheduleBasic($subscription, '100.00')->assertSessionHasErrors('subscription');
        $this->scheduleBasic($subscription)->assertSessionHasNoErrors();
        $this->package('basic')->update(['monthly_price' => '399.00']);
        $this->travel(1)->days();
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertSame('blocked', $subscription->fresh()->plan_change_status);
        $this->assertFalse($subscription->fresh()->auto_renew);
        $this->assertDatabaseCount('acs_payment_transactions', 0);
    }

    private function scheduleBasic(TeacherSubscription $subscription, string $price = '299.00'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($subscription->teacher->fresh())->post(route('teacher.subscription.schedule-change', $this->package('basic')), [
            'monthly_price' => $price,
            'effective_at' => $subscription->expires_at->timestamp,
            'confirm_change' => 1,
        ]);
    }

    /** @return list<Group> */
    private function createFourGroups(User $teacher): array
    {
        $groups = [];
        foreach (range(1, 4) as $index) {
            $groups[] = Group::create(['teacher_id' => $teacher->id, 'name' => 'Grupo '.$index, 'subject' => 'Programación',
                'access_folio' => 'F'.$teacher->id.'G'.$index, 'is_closed' => false]);
        }
        return $groups;
    }

    private function subscription(string $last4, \DateTimeInterface $expiresAt, string $tier = 'basic'): TeacherSubscription
    {
        $teacher = $this->verifiedTeacher();

        return TeacherSubscription::create([
            'teacher_id' => $teacher->id,
            'subscription_package_id' => $this->package($tier)->id,
            'payment_status' => 'paid',
            'starts_at' => now()->subMonth(),
            'expires_at' => $expiresAt,
            'auto_renew' => true,
            'card_brand' => 'Visa',
            'card_last4' => $last4,
            'card_holder_name' => 'Elena Morales Vega',
        ]);
    }

    private function package(string $tier): SubscriptionPackage
    {
        return SubscriptionPackage::where('tier', $tier)->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    private function cardPayload(string $number): array
    {
        return [
            'payment_method' => 'card',
            'card_holder_name' => 'Elena Morales Vega',
            'card_number' => $number,
            'card_expiry' => '12/30',
            'card_cvv' => '123',
            'authorize_recurring' => '1',
        ];
    }

    private function verifiedTeacher(): User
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

        return $teacher->fresh();
    }
}
