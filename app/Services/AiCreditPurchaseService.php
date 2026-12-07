<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AiCreditPurchaseService.php
 * Ubicación:      app/Services/AiCreditPurchaseService.php
 * Requerimiento:  RF-IAR-008
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Compra de paquetes de créditos de IA aparte del paquete
 *                 docente con la pasarela simulada. Regla acordada (DE-03,
 *                 07/12/2026, pendiente de confirmación del cliente): 100
 *                 créditos por $99 MXN, solo para los planes Básico y
 *                 Avanzado; no caducan y se usan después de la cuota del ciclo.
 * ============================================================================
 */

namespace App\Services;

use App\Contracts\PaymentGatewayContract;
use App\Models\AiCreditPurchase;
use App\Models\AuditLog;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Exceptions\SubscriptionLimitExceededException;
use DomainException;
use Illuminate\Support\Facades\DB;

class AiCreditPurchaseService
{
    public const CREDITS_PER_PACK = 100;
    public const PRICE_PER_PACK = '99.00';
    public const MAX_PACKS = 10;
    public const ELIGIBLE_TIERS = ['basic', 'advanced'];

    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly PaymentGatewayContract $paymentGateway,
        private readonly SubscriptionLimitService $limits,
    ) {
    }

    /**
     * Paquete vigente del docente si puede comprar créditos; nulo en otro caso.
     *
     * @param User $teacher Cuenta docente.
     * @return SubscriptionPackage|null
     */
    public function eligiblePackage(User $teacher): ?SubscriptionPackage
    {
        try {
            $package = $this->limits->resolveActivePackage($teacher);
        } catch (SubscriptionLimitExceededException) {
            return null;
        }

        return $package !== null && in_array($package->tier, self::ELIGIBLE_TIERS, true) ? $package : null;
    }

    /**
     * Cobra los paquetes con la tarjeta indicada y abona los créditos si el pago se aprueba.
     *
     * @param User $teacher Cuenta docente.
     * @param int $packs Cantidad de paquetes de créditos.
     * @param array<string, mixed> $cardData Datos validados de la tarjeta.
     * @param string|null $ipAddress Dirección IP de la solicitud.
     * @param string|null $userAgent Agente de usuario de la solicitud.
     * @return PaymentTransaction Operación registrada, aprobada o rechazada.
     *
     * @throws DomainException Si el plan del docente no permite comprar créditos.
     */
    public function purchase(User $teacher, int $packs, array $cardData, ?string $ipAddress, ?string $userAgent): PaymentTransaction
    {
        return DB::transaction(function () use ($teacher, $packs, $cardData, $ipAddress, $userAgent): PaymentTransaction {
            $locked = User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $package = $this->eligiblePackage($locked);
            if ($package === null) {
                throw new DomainException('La compra de créditos está disponible para los planes Básico y Avanzado vigentes');
            }

            $credits = $packs * self::CREDITS_PER_PACK;
            $amount = bcmul(self::PRICE_PER_PACK, (string) $packs, 2);
            $result = $this->paymentGateway->process($package, $locked, $cardData + [
                'payment_method' => PaymentTransaction::METHOD_CARD,
                'authorize_recurring' => false,
            ]);

            $transaction = PaymentTransaction::create([
                'reference_code' => $this->referenceCode(),
                'teacher_id' => $locked->id,
                'subscription_package_id' => $package->id,
                'teacher_subscription_id' => $locked->subscription?->id,
                'gateway_provider' => $result['provider'],
                'payment_method' => $result['method'],
                'status' => $result['approved'] ? PaymentTransaction::STATUS_PAID : PaymentTransaction::STATUS_FAILED,
                'concept' => PaymentTransaction::CONCEPT_AI_CREDITS,
                'amount' => $amount,
                'currency' => 'MXN',
                'card_brand' => $result['card_brand'],
                'card_last4' => $result['card_last4'],
                'card_holder_name' => $result['card_holder_name'],
                'spei_tracking_key' => null,
                'failure_code' => $result['approved'] ? null : $result['failure_code'],
                'failure_message' => $result['approved'] ? null : $result['failure_message'],
                'metadata' => ($result['metadata'] ?? []) + ['credits' => $credits, 'packs' => $packs],
                'paid_at' => $result['approved'] ? now() : null,
            ]);

            if ($result['approved']) {
                AiCreditPurchase::create([
                    'teacher_id' => $locked->id,
                    'payment_transaction_id' => $transaction->id,
                    'credits' => $credits,
                    'credits_remaining' => $credits,
                    'amount' => $amount,
                    'currency' => 'MXN',
                ]);
            }

            AuditLog::create([
                'user_id' => $locked->id,
                'action' => $result['approved'] ? 'ai_credits.purchased' : 'ai_credits.purchase_failed',
                'auditable_type' => PaymentTransaction::class,
                'auditable_id' => $transaction->id,
                'new_values' => [
                    'reference_code' => $transaction->reference_code,
                    'credits' => $credits,
                    'amount' => $amount,
                    'card_last4' => $result['card_last4'],
                ],
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ]);

            return $transaction;
        });
    }

    /**
     * Folio único de la operación con el mismo formato de los pagos de suscripción.
     *
     * @return string
     */
    private function referenceCode(): string
    {
        do {
            $suffix = '';
            for ($index = 0; $index < 6; $index++) {
                $suffix .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $candidate = sprintf('ACS-PAY-%s-%s', now()->format('Ymd'), $suffix);
        } while (PaymentTransaction::where('reference_code', $candidate)->exists());

        return $candidate;
    }
}
