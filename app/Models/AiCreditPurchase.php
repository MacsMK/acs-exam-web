<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AiCreditPurchase.php
 * Ubicación:      app/Models/AiCreditPurchase.php
 * Requerimiento:  RF-IAR-008, RF-ADM-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Paquete de créditos de IA comprado aparte del paquete
 *                 docente, con su saldo pendiente (acs_ai_credit_purchases,
 *                 BD01-2026-050).
 * ============================================================================
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCreditPurchase extends Model
{
    protected $table = 'acs_ai_credit_purchases';

    protected $fillable = [
        'teacher_id',
        'payment_transaction_id',
        'credits',
        'credits_remaining',
        'amount',
        'currency',
    ];

    /**
     * Conversión de atributos.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'credits_remaining' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * Docente que compró los créditos.
     *
     * @return BelongsTo<User, AiCreditPurchase>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * Operación de pago que respalda la compra.
     *
     * @return BelongsTo<PaymentTransaction, AiCreditPurchase>
     */
    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }
}
