<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ResetPasswordNotification.php
 * Ubicación:      app/Notifications/ResetPasswordNotification.php
 * Requerimiento:  RF-AUT (Recuperación de contraseña web)
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 01/12/2026
 * Descripción:    Notificación institucional en español para el envío del
 *                 enlace temporal de restablecimiento de contraseña.
 * ============================================================================
 */

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Notificación por correo electrónico para restablecimiento de contraseña.
 *
 * @package App\Notifications
 */
class ResetPasswordNotification extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage())
            ->subject('Restablecer contraseña - A-Code Solutions')
            ->greeting('Hola,')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta en A-Code Solutions.')
            ->action('Restablecer contraseña', $url)
            ->line("Este enlace de recuperación expirará en {$expireMinutes} minutos.")
            ->line('Si no solicitaste este cambio, puedes ignorar este correo de forma segura.')
            ->salutation('Atentamente, Equipo de A-Code Solutions');
    }
}
