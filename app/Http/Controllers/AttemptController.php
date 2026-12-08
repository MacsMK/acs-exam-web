<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AttemptController.php
 * Ubicación:      app/Http/Controllers/AttemptController.php
 * Requerimiento:  RF-EXA-029, RF-EXA-031, RF-EXA-033, RF-EXA-040, RF-EXA-041,
 *                 RF-EXA-045, RF-EXA-048, RF-EXA-049, RF-EXA-053, RF-REP-005,
 *                 RNF-CON-003
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.2
 * Fecha Creación: 26/10/2026
 * Descripción:    Versión web (sesión) de la aplicación de examen (MPW-V3
 *                 §5.6, §6.1, §6.3): delega a AttemptService y bloquea envíos
 *                 fuera de secuencia o en intentos inactivos.
 * ============================================================================
 */

namespace App\Http\Controllers;

use App\Http\Requests\AttemptAnswerWebRequest;
use App\Http\Requests\AttemptIncidentStoreRequest;
use App\Http\Requests\AttemptTakeRequest;
use App\Models\Exam;
use App\Models\StudentAttempt;
use App\Services\AttemptService;
use App\Services\StudentResultService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class AttemptController extends Controller
{
    private const OTHER_SESSION_MESSAGE = 'Este intento está abierto en otra sesión o dispositivo. Ciérralo ahí o espera un minuto e inténtalo de nuevo.';

    public function __construct(
        private readonly AttemptService $attemptService,
        private readonly StudentResultService $studentResultService,
    ) {
    }

    public function start(AttemptTakeRequest $request, Exam $exam): RedirectResponse
    {
        try {
            $attempt = $this->attemptService->start($exam, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['exam' => $e->getMessage()]);
        }

        if ($attempt->status !== 'in_progress') {
            return to_route('attempts.result', $attempt);
        }

        if (! $this->attemptService->acquireSession($attempt, $this->sessionHolder())) {
            return redirect()->route('student.exams.index')->withErrors(['attempt' => self::OTHER_SESSION_MESSAGE]);
        }

        return redirect()->route('attempts.show', $attempt);
    }

    public function show(StudentAttempt $attempt): View|RedirectResponse
    {
        $this->authorizeOwnership($attempt);

        $attempt = $this->attemptService->closeIfDue($attempt->refresh());
        if ($attempt->status !== 'in_progress') {
            return redirect()->route('attempts.result', $attempt);
        }

        if (! $this->attemptService->acquireSession($attempt, $this->sessionHolder())) {
            return redirect()->route('student.exams.index')->withErrors(['attempt' => self::OTHER_SESSION_MESSAGE]);
        }

        $attempt->loadMissing('exam');
        if ($attempt->free_close_at !== null) {
            $current = $this->attemptService->currentQuestion($attempt, request()->integer('pregunta', 0));
            abort_if($current === null, 404);
            $answer = $attempt->answers()->where('exam_question_id', $current['exam_question_id'])->first();

            return view('exams.take-exam', ['attempt' => $attempt, 'current' => $current,
                'draft' => $answer?->answer_payload, 'revision' => (int) $answer?->free_revision]);
        }
        $current = $this->attemptService->currentUnansweredQuestion($attempt);

        if ($current === null) {
            $attempt = $this->attemptService->submitFinal($attempt, $this->sessionHolder());

            return redirect()->route('attempts.result', $attempt);
        }

        return view('exams.take-exam', [
            'attempt' => $attempt,
            'current' => $current,
            // Borrador guardado de la pregunta activa (RF-EXA-040, RF-EXA-048)
            'draft' => $this->attemptService->draftFor($attempt, (int) $current['exam_question_id']),
        ]);
    }

    public function answer(AttemptAnswerWebRequest $request, StudentAttempt $attempt): RedirectResponse
    {
        $this->authorizeOwnership($attempt);

        if ($attempt->status !== 'in_progress') {
            return redirect()->route('attempts.result', $attempt)
                ->withErrors(['attempt' => 'El intento ya no se encuentra activo.']);
        }

        if (! $this->attemptService->sessionAvailable($attempt, $this->sessionHolder())) {
            return redirect()->route('student.exams.index')->withErrors(['attempt' => self::OTHER_SESSION_MESSAGE]);
        }

        $data = $request->validated();
        if ($attempt->free_close_at !== null) {
            $index = (int) ($data['next_index'] ?? 0);
            abort_unless(array_key_exists($index, $attempt->question_sequence_payload), 404);
            try {
                $this->attemptService->saveFreeAnswer(
                    $attempt,
                    (int) $data['exam_question_id'],
                    $this->answerPayloadFrom($request),
                    (int) ($data['revision'] ?? 0),
                    $this->sessionHolder()
                );
                if ($request->boolean('finish_after_save')) {
                    $this->attemptService->submitFinal($attempt, $this->sessionHolder());
                    return to_route('attempts.result', $attempt);
                }
            } catch (DomainException $e) {
                if ($attempt->fresh()->status !== 'in_progress') {
                    return to_route('attempts.result', $attempt);
                }
                return back()->withErrors(['attempt' => $e->getMessage()]);
            }
            return to_route('attempts.show', ['attempt' => $attempt, 'pregunta' => $index]);
        }
        $current = $this->attemptService->currentUnansweredQuestion($attempt);

        if ($current === null || (int) $current['exam_question_id'] !== (int) $data['exam_question_id']) {
            abort_if($request->expectsJson(), 409, 'La pregunta enviada no corresponde al reactivo activo en secuencia.');

            // Un doble clic o el botón Atrás reenvían un reactivo ya respondido: no se guarda y el examen continúa.
            return redirect()->route('attempts.show', $attempt)
                ->with('status', 'La pregunta enviada ya no corresponde al reactivo activo. Continúa con el reactivo actual.');
        }

        $answerPayload = $this->answerPayloadFrom($request);

        try {
            $isLate = $this->attemptService->submitAnswer($attempt, (int) $data['exam_question_id'], $answerPayload, $this->sessionHolder());
        } catch (DomainException $e) {
            return redirect()->route('attempts.result', $attempt)->withErrors(['attempt' => $e->getMessage()]);
        }

        $next = redirect()->route('attempts.show', $attempt);

        // Mensaje oficial "Tiempo agotado" (MPW-V3 §7.8) cuando la respuesta llegó fuera de tiempo.
        return $isLate
            ? $next->with('status', 'El tiempo asignado a este reactivo ha concluido. Tu avance fue guardado.')
            : $next;
    }

    /**
     * Registra un incidente anti-trampa detectado en el navegador web durante
     * el intento activo y emite el evento en vivo por Reverb (MPW-V3 §7.7, ADR-042).
     */
    public function incident(AttemptIncidentStoreRequest $request, StudentAttempt $attempt): JsonResponse
    {
        $this->authorizeOwnership($attempt);

        $attempt = $this->attemptService->closeFreeIfDue($attempt);
        if ($attempt->status !== 'in_progress') {
            return response()->json([
                'incidents_count' => (int) $attempt->incidents_count,
                'status' => $attempt->status,
                'cancelled' => $attempt->status === 'cancelled_by_incident',
                'redirect_url' => route('attempts.result', $attempt),
            ]);
        }

        try {
            $updated = $this->attemptService->reportIncident(
                $attempt,
                (string) $request->validated('incident_type'),
                (string) ($request->validated('description') ?? 'Cambio de pestaña o pérdida de foco detectada en navegador web.'),
                $this->sessionHolder(),
            );
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'incidents_count' => (int) $updated->incidents_count,
            'status' => $updated->status,
            'cancelled' => $updated->status === 'cancelled_by_incident',
            'redirect_url' => route('attempts.result', $updated),
        ]);
    }

    public function finish(StudentAttempt $attempt): RedirectResponse
    {
        $this->authorizeOwnership($attempt);

        if ($attempt->status !== 'in_progress') {
            return redirect()->route('attempts.result', $attempt);
        }

        if (! $this->attemptService->sessionAvailable($attempt, $this->sessionHolder())) {
            return to_route('student.exams.index')->withErrors(['attempt' => self::OTHER_SESSION_MESSAGE]);
        }
        try {
            $attempt = $this->attemptService->submitFinal($attempt, $this->sessionHolder());
        } catch (DomainException $e) {
            return redirect()->route('attempts.result', $attempt)->withErrors(['attempt' => $e->getMessage()]);
        }

        return redirect()->route('attempts.result', $attempt);
    }

    public function result(StudentAttempt $attempt): View|RedirectResponse
    {
        $this->authorizeOwnership($attempt);

        $attempt = $this->attemptService->closeIfDue($attempt);
        if ($attempt->status === 'in_progress') {
            return to_route('attempts.show', $attempt);
        }

        $attempt->load('exam', 'answers.examQuestion.question', 'group.teacher');
        $summary = $this->studentResultService->buildWebResultSummary($attempt);

        // Los puntos por apartado solo se muestran con la calificación publicada (RF-REP-004).
        $sections = $summary['grade']['status'] === 'published'
            ? ($this->studentResultService->detail($attempt)['sections'] ?? [])
            : [];

        return view('exams.result-summary', [
            'attempt' => $attempt,
            'reviewAvailable' => $this->studentResultService->reviewIsAvailable($attempt),
            'summary' => $summary,
            'sections' => $sections,
        ]);
    }

    /**
     * Consulta autorizada de respuestas y soluciones modelo (RF-REP-005 / P-172).
     */
    public function review(StudentAttempt $attempt): View
    {
        $this->authorizeOwnership($attempt);

        $reviewData = $this->studentResultService->review($attempt);

        return view('student.exams.review', [
            'attempt' => $attempt->loadMissing('exam', 'group.teacher'),
            'reviewData' => $reviewData,
        ]);
    }

    /**
     * Guarda el borrador de la pregunta activa sin calificarla (RF-EXA-040). La
     * vista solo marca la respuesta como guardada al recibir esta confirmación
     * (RF-EXA-041).
     */
    public function draft(AttemptAnswerWebRequest $request, StudentAttempt $attempt): JsonResponse
    {
        $this->authorizeOwnership($attempt);

        if (! $this->attemptService->sessionAvailable($attempt, $this->sessionHolder())) {
            return response()->json(['saved' => false, 'message' => self::OTHER_SESSION_MESSAGE], 409);
        }

        try {
            if ($attempt->free_close_at !== null) {
                $revision = $this->attemptService->saveFreeAnswer(
                    $attempt,
                    $request->integer('exam_question_id'),
                    $this->answerPayloadFrom($request),
                    $request->integer('revision'),
                    $this->sessionHolder()
                );
                return response()->json(['saved' => true, 'revision' => $revision]);
            }
            $savedAt = $this->attemptService->saveDraft(
                $attempt,
                (int) $request->validated('exam_question_id'),
                $this->answerPayloadFrom($request),
                $this->sessionHolder(),
            );
        } catch (DomainException $e) {
            return response()->json(['saved' => false, 'message' => $e->getMessage()], 409);
        }

        return response()->json(['saved' => true, 'saved_at' => $savedAt->toIso8601String()]);
    }

    /**
     * Normaliza la respuesta del formulario web según el tipo de pregunta.
     */
    private function answerPayloadFrom(AttemptAnswerWebRequest $request): mixed
    {
        return match (true) {
            $request->filled('selected_option_index') => ['selected_option_index' => (int) $request->input('selected_option_index')],
            $request->has('pairs') => $request->input('pairs'),
            $request->has('given_answer') => $request->input('given_answer'),
            default => (string) ($request->input('answer_text') ?? ''),
        };
    }

    /**
     * Señal de presencia de la pestaña que presenta el intento (RF-EXA-049).
     */
    public function heartbeat(StudentAttempt $attempt): JsonResponse
    {
        $this->authorizeOwnership($attempt);

        $attempt = $this->attemptService->closeFreeIfDue($attempt);
        if ($attempt->status !== 'in_progress') {
            return response()->json(['active' => false, 'redirect_url' => route('attempts.result', $attempt)], 409);
        }

        if (! $this->attemptService->acquireSession($attempt, $this->sessionHolder())) {
            return response()->json([
                'active' => false,
                'message' => self::OTHER_SESSION_MESSAGE,
                'redirect_url' => route('student.exams.index'),
            ], 409);
        }

        return response()->json(['active' => true]);
    }

    private function sessionHolder(): string
    {
        return 'web:' . request()->session()->getId();
    }

    /**
     * Comprueba la titularidad y el acceso vigente al grupo (RF-GRU-011/012/019).
     *
     * @param StudentAttempt $attempt Intento que el estudiante quiere usar.
     * @return void
     */
    private function authorizeOwnership(StudentAttempt $attempt): void
    {
        $studentId = request()->user()->id;
        abort_unless($attempt->student_id === $studentId && StudentAttempt::query()->whereKey($attempt->id)
            ->inCurrentGroupsOfStudent($studentId)->exists(), 403);
    }
}
