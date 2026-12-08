<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        RenewalCardController.php
 * Ubicación:      app/Http/Controllers/RenewalCardController.php
 * Requerimiento:  RF-SUS-005, RF-SUS-014, ADR-058, ADR-071
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Autorización o sustitución de la tarjeta de renovación del
 *                 docente desde «Mi suscripción»: muestra el formulario y
 *                 guarda la tarjeta aprobada por la pasarela simulada con el
 *                 consentimiento del titular, sin generar cargo.
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRenewalCardRequest;
use App\Services\TeacherSubscriptionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RenewalCardController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $teacher = $request->user();
        $subscription = $teacher->subscription;
        if (! $subscription?->canManageRenewalCard()) {
            return to_route('teacher.subscription.index')->withErrors([
                'subscription' => 'Se necesita una suscripción vigente o en reintento para autorizar una tarjeta',
            ]);
        }

        return view('teacher.subscription.renewal-card', compact('teacher', 'subscription'));
    }

    public function update(UpdateRenewalCardRequest $request, TeacherSubscriptionService $service): RedirectResponse
    {
        try {
            $service->updateRenewalCard($request->user(), $request->validated(), $request->ip(), $request->userAgent());
        } catch (DomainException $error) {
            return to_route('teacher.subscription.index')->withErrors(['subscription' => $error->getMessage()]);
        }

        return to_route('teacher.subscription.index')->with('status', 'Tarjeta de renovación autorizada');
    }
}
