<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SubscriptionPlanChangeController.php
 * Ubicación:      app/Http/Controllers/SubscriptionPlanChangeController.php
 * Requerimiento:  RF-SUS-016 (DE-06), RF-SUS-007..010, ADR-071
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Reducción de plan al vencimiento: simula el cambio con sus
 *                 excedentes, programa el destino con su tarifa y fecha de
 *                 corte, y lo cancela para conservar el plan actual.
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Models\SubscriptionPackage;
use App\Services\SubscriptionPlanChangeService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionPlanChangeController extends Controller
{
    public function __construct(private readonly SubscriptionPlanChangeService $changes)
    {
    }

    public function show(Request $request, SubscriptionPackage $package): View|RedirectResponse
    {
        try {
            return view('teacher.subscription.change', $this->changes->preview($request->user(), $package));
        } catch (DomainException $exception) {
            return to_route('teacher.subscription.index')->withErrors(['subscription' => $exception->getMessage()]);
        }
    }

    public function store(Request $request, SubscriptionPackage $package): RedirectResponse
    {
        $input = $request->validate([
            'monthly_price' => ['required', 'decimal:2'],
            'effective_at' => ['required', 'integer'],
            'confirm_change' => ['accepted'],
        ], [
            'confirm_change.accepted' => 'Confirma el cambio de plan antes de programarlo',
            'monthly_price.*' => 'Revisa el precio vigente del paquete',
            'effective_at.*' => 'Revisa la fecha de vencimiento de la suscripción',
        ]);
        try {
            $this->changes->schedule($request->user(), $package, (string) $input['monthly_price'], (int) $input['effective_at']);
        } catch (DomainException $exception) {
            return to_route('teacher.subscription.change', $package)->withErrors(['subscription' => $exception->getMessage()]);
        }

        return to_route('teacher.subscription.index')->with('status', 'Se programó la reducción para el fin de tu periodo pagado.');
    }

    public function destroy(Request $request, SubscriptionPackage $package): RedirectResponse
    {
        $input = $request->validate(['effective_at' => ['required', 'integer']]);
        try {
            $this->changes->cancel($request->user(), $package, (int) $input['effective_at']);
        } catch (DomainException $exception) {
            return to_route('teacher.subscription.index')->withErrors(['subscription' => $exception->getMessage()]);
        }

        return to_route('teacher.subscription.index')->with('status', 'Cancelaste la reducción programada.');
    }
}
