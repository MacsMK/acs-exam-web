<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Archivo:     PasswordResetController.php
 * Ubicación:   app/Http/Controllers/Auth/PasswordResetController.php
 * Descripción: Controlador delgado (Skinny Controller) para solicitud de
 *              enlace de recuperación y restablecimiento de contraseña web.
 *              Delega la validación a FormRequests (ADR-017) y la lógica al
 *              servicio AuthService.
 * ============================================================================
 */

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Services\AuthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PasswordResetController extends Controller
{
    public function __construct(private readonly AuthService $authService)
    {
    }

    public function showLinkRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(ForgotPasswordRequest $request): RedirectResponse
    {
        $status = $this->authService->sendPasswordResetLink(
            $request->string('email')->toString()
        );

        return back()->with('status', $status);
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(ResetPasswordRequest $request): RedirectResponse
    {
        $this->authService->resetPassword($request->validated());

        return redirect()
            ->route('auth.login.show')
            ->with('status', 'Tu contraseña ha sido restablecida correctamente. Ya puedes iniciar sesión.');
    }
}
