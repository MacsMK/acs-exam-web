<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SubscriptionPlanChangeService.php
 * Ubicación:      app/Services/SubscriptionPlanChangeService.php
 * Requerimiento:  RF-SUS-016 (DE-06), RF-SUS-007..010, ADR-071
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Simula, programa y cancela la reducción de plan al
 *                 vencimiento: exige un destino vigente, de menor precio y
 *                 compatible con el uso actual, y guarda destino, tarifa
 *                 autorizada y fase del cambio.
 * ============================================================================
 */

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SubscriptionPackage;
use App\Models\TeacherSubscription;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class SubscriptionPlanChangeService
{
    public function __construct(private readonly SubscriptionLimitService $limits)
    {
    }

    public function preview(User $teacher, SubscriptionPackage $package): array
    {
        $subscription = $teacher->subscription;
        $this->ensureLowerPlan($subscription, $package);

        return [
            'current' => $subscription,
            'package' => $package,
            'fit' => $this->limits->assessPackageFit($teacher, $package),
            'seatsPerGroup' => $this->limits->studentLimit($package),
        ];
    }

    public function schedule(User $teacher, SubscriptionPackage $package, string $price, int $cutoff): void
    {
        DB::transaction(function () use ($teacher, $package, $price, $cutoff): void {
            $teacher = User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $subscription = $teacher->teacherSubscriptions()->lockForUpdate()->first();
            $target = SubscriptionPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            $this->ensureLowerPlan($subscription, $target);
            if ($price !== $target->monthly_price || $cutoff !== $subscription->expires_at->getTimestamp()) {
                throw new DomainException('El precio o la fecha del cambio se actualizó. Revisa los datos antes de confirmar.');
            }
            if ($subscription->scheduled_package_id !== null) {
                if ((int) $subscription->scheduled_package_id === (int) $target->id && $subscription->scheduled_monthly_price === $price) {
                    return;
                }
                throw new DomainException('Cancela el cambio que ya programaste antes de elegir otro.');
            }

            $fit = $this->limits->assessPackageFit($teacher, $target);
            if (! $fit['compatible']) {
                throw new DomainException('Revisa los excedentes de tu cuenta antes de programar la reducción.');
            }

            $subscription->update([
                'scheduled_package_id' => $target->id,
                'scheduled_monthly_price' => $target->monthly_price,
                'plan_change_status' => TeacherSubscription::CHANGE_SCHEDULED,
            ]);
            $this->audit($subscription, 'subscription.downgrade_scheduled', $target);
        });
    }

    public function cancel(User $teacher, SubscriptionPackage $package, int $cutoff): void
    {
        DB::transaction(function () use ($teacher, $package, $cutoff): void {
            $teacher = User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $subscription = $teacher->teacherSubscriptions()->lockForUpdate()->first();
            if (! $subscription?->canSchedulePlanChange()
                || $subscription->plan_change_status !== TeacherSubscription::CHANGE_SCHEDULED
                || (int) $subscription->scheduled_package_id !== (int) $package->id
                || $subscription->expires_at->getTimestamp() !== $cutoff) {
                throw new DomainException('El cambio ya no está disponible para cancelación. Consulta el estado de tu suscripción.');
            }
            $this->audit($subscription, 'subscription.downgrade_cancelled', $package);
            $subscription->update(TeacherSubscription::CLEAR_PLAN_CHANGE);
        });
    }

    private function ensureLowerPlan(?TeacherSubscription $subscription, SubscriptionPackage $target): void
    {
        abort_unless($target->is_active, 404);
        if (! $subscription?->canSchedulePlanChange() || (float) $target->monthly_price >= (float) $subscription->subscriptionPackage->monthly_price) {
            throw new DomainException('La reducción requiere un periodo pagado vigente y un paquete de menor precio.');
        }
    }

    private function audit(TeacherSubscription $subscription, string $action, SubscriptionPackage $target): void
    {
        AuditLog::create([
            'user_id' => $subscription->teacher_id,
            'action' => $action,
            'auditable_type' => TeacherSubscription::class,
            'auditable_id' => $subscription->id,
            'new_values' => [
                'current_package_id' => $subscription->subscription_package_id,
                'target_package_id' => $target->id,
                'monthly_price' => $subscription->scheduled_monthly_price,
                'effective_at' => $subscription->expires_at->toIso8601String(),
            ],
        ]);
    }
}
