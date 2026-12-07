<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AdminPackageController.php
 * Ubicación:      app/Http/Controllers/AdminPackageController.php
 * Requerimiento:  RF-ADM-008, RF-ADM-009
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Permite al superadministrador modificar el precio y las
 *                 capacidades de los tres niveles. El precio nuevo aplica a
 *                 contrataciones nuevas y a la siguiente renovación; las
 *                 capacidades aplican de inmediato y los recursos que ya
 *                 excedan el nuevo límite se conservan, pero no se pueden
 *                 crear más (DE-03, acuerdo del 07/12/2026).
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSubscriptionPackageRequest;
use App\Models\AuditLog;
use App\Models\SubscriptionPackage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class AdminPackageController extends Controller
{
    /**
     * Lista los paquetes de pago con su precio y capacidades.
     *
     * @return View
     */
    public function index(): View
    {
        return view('admin.packages.index', [
            'packages' => SubscriptionPackage::orderBy('monthly_price')->get(),
        ]);
    }

    /**
     * Actualiza el precio y las capacidades de un paquete y lo registra en la bitácora.
     *
     * @param UpdateSubscriptionPackageRequest $request Solicitud validada.
     * @param SubscriptionPackage $package Paquete modificado.
     * @return RedirectResponse
     */
    public function update(UpdateSubscriptionPackageRequest $request, SubscriptionPackage $package): RedirectResponse
    {
        $fields = ['monthly_price', 'max_groups', 'max_questions', 'max_concurrent_students', 'max_active_exams', 'ai_requests_limit'];
        $new = $request->safe()->only($fields);
        foreach ($fields as $field) {
            $new[$field] ??= null;
        }

        DB::transaction(function () use ($request, $package, $fields, $new): void {
            $locked = SubscriptionPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            $old = $locked->only($fields);
            $locked->forceFill($new)->save();

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin.package_updated',
                'auditable_type' => SubscriptionPackage::class,
                'auditable_id' => $locked->id,
                'old_values' => $old,
                'new_values' => $locked->only($fields),
            ]);
        });

        return to_route('admin.packages.index')->with('status', 'Paquete '.$package->name.' actualizado');
    }
}
