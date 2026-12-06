<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TeacherAccountSuspended.php
 * Ubicación:      app/Events/TeacherAccountSuspended.php
 * Requerimiento:  RF-ADM-003, ADR-042
 * Autor:          Equipo 4 (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 27/11/2026
 * Descripción:    Evento en tiempo real emitido cuando el superadministrador
 *                 suspende la cuenta de un docente.
 * ============================================================================
 */

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Notifica al instante en el canal privado del docente que su cuenta fue suspendida.
 */
class TeacherAccountSuspended implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * Inicializa el evento con el identificador del docente suspendido.
     *
     * @param int $teacherId Identificador del usuario docente en acs_users.
     * @param string $message Mensaje institucional mostrado al docente.
     */
    public function __construct(
        public readonly int $teacherId,
        public readonly string $message = 'Tu cuenta ha sido suspendida. Comunícate con el administrador.',
    ) {
    }

    /**
     * Canal privado del usuario destinatario.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.' . $this->teacherId),
        ];
    }

    /**
     * Nombre del evento en el cliente WebSocket.
     *
     * @return string
     */
    public function broadcastAs(): string
    {
        return 'account.suspended';
    }

    /**
     * Carga útil enviada al navegador.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'teacher_id' => $this->teacherId,
            'message' => $this->message,
        ];
    }
}
