<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TeacherAiCreditsController.php
 * Ubicación:      app/Http/Controllers/TeacherAiCreditsController.php
 * Requerimiento:  RF-SUS-013, RF-IAR-001..014, ADR-059 (Monitor de Créditos IA)
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        2.1.0
 * Fecha Creación: 09/11/2026
 * Descripción:    Controlador Skinny para el monitor de créditos y evaluaciones
 *                 asistidas por IA, delegando la agregación a AiEvaluationService.
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseAiCreditsRequest;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\AiCreditPurchaseService;
use App\Services\AiEvaluationService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Controlador delgado del tablero docente de créditos de inteligencia artificial.
 *
 * @package App\Http\Controllers
 */
class TeacherAiCreditsController extends Controller
{
    /**
     * Inicializa el controlador inyectando el servicio de evaluación con IA.
     *
     * @param AiEvaluationService $aiEvaluationService Servicio de métricas y evaluación IA.
     */
    public function __construct(
        private readonly AiEvaluationService $aiEvaluationService,
        private readonly AiCreditPurchaseService $purchases,
    ) {
    }

    /**
     * Muestra el resumen de consumo de créditos, saldo disponible y driver activo de IA.
     *
     * @param Request $request Solicitud HTTP del docente autenticado.
     * @return View
     */
    public function index(Request $request): View
    {
        /** @var User $teacher */
        $teacher = $request->user();

        return view(
            'teacher.ai-credits.index',
            $this->aiEvaluationService->getTeacherAiCreditsOverview($teacher),
        );
    }

    /**
     * Formulario de compra de créditos de IA adicionales (RF-IAR-008).
     *
     * @param Request $request Solicitud HTTP del docente autenticado.
     * @return View|RedirectResponse
     */
    public function purchaseForm(Request $request): View|RedirectResponse
    {
        /** @var User $teacher */
        $teacher = $request->user();
        $package = $this->purchases->eligiblePackage($teacher);
        if ($package === null) {
            return to_route('teacher.ai-credits.index')
                ->withErrors(['packs' => 'La compra de créditos está disponible para los planes Básico y Avanzado vigentes']);
        }

        return view('teacher.ai-credits.purchase', [
            'teacher' => $teacher,
            'package' => $package,
            'creditsPerPack' => AiCreditPurchaseService::CREDITS_PER_PACK,
            'pricePerPack' => AiCreditPurchaseService::PRICE_PER_PACK,
            'maxPacks' => AiCreditPurchaseService::MAX_PACKS,
        ]);
    }

    /**
     * Cobra y abona los créditos comprados (RF-IAR-008).
     *
     * @param PurchaseAiCreditsRequest $request Solicitud validada.
     * @return RedirectResponse
     */
    public function purchase(PurchaseAiCreditsRequest $request): RedirectResponse
    {
        /** @var User $teacher */
        $teacher = $request->user();

        try {
            $transaction = $this->purchases->purchase(
                $teacher,
                (int) $request->validated('packs'),
                $request->safe()->only(['card_holder_name', 'card_number', 'card_expiry', 'card_cvv']),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['packs' => $exception->getMessage()]);
        }

        if ($transaction->status !== PaymentTransaction::STATUS_PAID) {
            return back()->withInput($request->only('packs', 'card_holder_name'))
                ->withErrors(['card_number' => $transaction->failure_message ?? 'El pago fue rechazado']);
        }

        return to_route('teacher.ai-credits.index')->with(
            'status',
            sprintf('Se abonaron %d créditos de IA. Folio %s', $transaction->metadata['credits'] ?? 0, $transaction->reference_code)
        );
    }
}
