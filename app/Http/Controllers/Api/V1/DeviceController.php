<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        DeviceController.php
 * Ubicación:      app/Http/Controllers/Api/V1/DeviceController.php
 * Requerimiento:  RF-EXA-054, RNF-CON-003
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.1
 * Fecha Creación: 26/10/2026
 * Descripción:    api.v1.devices.store (MPM-V3 §6.8, MPW-V3 §6.3): registra
 *                 el token de Firebase Cloud Messaging del dispositivo.
 * ============================================================================
 */

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceRegisterRequest;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
    public function store(DeviceRegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $platform = in_array($data['platform'] ?? 'android', ['android', 'ios'], true)
            ? $data['platform']
            : 'android';

        DB::transaction(function () use ($request, $data, $platform): void {
            // Bloquear la cuenta serializa dos registros simultáneos del mismo token y evita filas duplicadas.
            User::query()->whereKey($request->user()->id)->lockForUpdate()->first();

            UserDevice::updateOrCreate(
                ['user_id' => $request->user()->id, 'fcm_token' => $data['token']],
                ['platform' => $platform, 'last_active_at' => now()],
            );
        });

        return ApiResponse::success(null, 'Dispositivo registrado.');
    }
}
