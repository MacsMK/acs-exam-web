<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AdminPrivacyNoticeController.php
 * Ubicación:      app/Http/Controllers/AdminPrivacyNoticeController.php
 * Requerimiento:  RF-ADM-016
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Permite al superadministrador publicar versiones del aviso
 *                 de privacidad conservando las anteriores y su entrada en vigor.
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Http\Requests\PublishPrivacyNoticeRequest;
use App\Models\PrivacyNotice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminPrivacyNoticeController extends Controller
{
    /**
     * Lista las versiones publicadas ordenadas por entrada en vigor.
     *
     * @return View
     */
    public function index(): View
    {
        return view('admin.privacy.index', [
            'versions' => PrivacyNotice::orderByDesc('published_at')->orderByDesc('id')->paginate(15),
            'current' => PrivacyNotice::current(),
        ]);
    }

    /**
     * Publica una nueva versión; las anteriores se conservan sin cambios.
     *
     * @param PublishPrivacyNoticeRequest $request Solicitud validada.
     * @return RedirectResponse
     */
    public function store(PublishPrivacyNoticeRequest $request): RedirectResponse
    {
        PrivacyNotice::create($request->validated());

        return to_route('admin.privacy.index')->with('status', 'Versión del aviso de privacidad publicada');
    }
}
