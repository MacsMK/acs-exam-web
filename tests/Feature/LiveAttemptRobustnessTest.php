<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        LiveAttemptRobustnessTest.php
 * Ubicación:      tests/Feature/LiveAttemptRobustnessTest.php
 * Requerimiento:  RNF-SEG-010, RNF-CON-003, RF-EXA-040
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Envía respuestas, borradores, incidentes y presencia
 *                 manipulados a un intento en curso, en la web y en la API,
 *                 y verifica que ninguno provoque un error 500 ni registre
 *                 una respuesta indebida.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSection;
use App\Models\Group;
use App\Models\MultipleChoiceItem;
use App\Models\Question;
use App\Models\StudentAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveAttemptRobustnessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Cargas manipuladas para responder un reactivo.
     *
     * @param int $questionId Reactivo activo.
     * @param int $foreignQuestionId Reactivo de otro examen.
     * @return array<string, array<string, mixed>>
     */
    private function manipulatedAnswers(int $questionId, int $foreignQuestionId): array
    {
        return [
            'todo como arreglo' => [
                'exam_question_id' => [$questionId], 'question_id' => [$questionId],
                'selected_option_index' => ['x'], 'selected_option_ids' => [['x']], 'answer_text' => ['x'],
                'text' => ['x'], 'code' => ['x'], 'given_answer' => [['x' => ['y']]], 'pairs' => [['left_id' => ['x']]],
                'revision' => ['x'], 'next_index' => ['x'], 'finish_after_save' => ['x'], 'time_spent_seconds' => ['x'],
            ],
            'reactivo de otro examen' => ['exam_question_id' => $foreignQuestionId, 'question_id' => $foreignQuestionId, 'selected_option_index' => 1],
            'reactivo inexistente' => ['exam_question_id' => 999999, 'question_id' => 999999, 'selected_option_index' => 1],
            'reactivo con texto' => ['exam_question_id' => 'abc', 'question_id' => 'abc'],
            'opción fuera de rango' => [
                'exam_question_id' => $questionId,
                'question_id' => $questionId,
                'selected_option_index' => 99,
                'selected_option_ids' => ['99'],
            ],
            'opción negativa' => ['exam_question_id' => $questionId, 'question_id' => $questionId, 'selected_option_index' => -1],
            'texto enorme' => [
                'exam_question_id' => $questionId,
                'question_id' => $questionId,
                'answer_text' => str_repeat('Ñ', 100000),
                'text' => str_repeat('Ñ', 100000),
            ],
            'pares mal formados' => ['exam_question_id' => $questionId, 'question_id' => $questionId, 'pairs' => 'x'],
            'respuesta como objeto' => ['exam_question_id' => $questionId, 'question_id' => $questionId, 'given_answer' => ['a' => ['b' => ['c' => 1]]]],
        ];
    }

    /**
     * Las respuestas manipuladas en la web no provocan un error 500.
     *
     * @return void
     */
    public function test_web_attempt_rejects_manipulated_answers_without_server_error(): void
    {
        [$exam, $student, $foreignQuestionId] = $this->examWithTwoQuestions();

        $start = $this->actingAs($student)->post(route('attempts.start', $exam))->assertRedirect();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $start->getCookie($cookie)->getValue());

        $attempt = StudentAttempt::query()->where('exam_id', $exam->id)->firstOrFail();
        $questionId = (int) $attempt->question_sequence_payload[0];

        foreach ($this->manipulatedAnswers($questionId, $foreignQuestionId) as $case => $payload) {
            $this->assertNoServerError($this->post(route('attempts.answer', $attempt), $payload), "responder: {$case}");
            $this->assertNoServerError($this->postJson(route('attempts.answer', $attempt), $payload), "responder JSON: {$case}");
            $this->assertNoServerError($this->postJson(route('attempts.draft', $attempt), $payload), "borrador: {$case}");
        }

        $this->assertNoServerError(
            $this->postJson(route('attempts.incident', $attempt), ['incident_type' => ['x'], 'description' => ['y']]),
            'incidente con arreglos',
        );
        $this->assertNoServerError($this->postJson(route('attempts.incident', $attempt), ['incident_type' => 'inventado']), 'incidente inventado');
        $this->assertNoServerError($this->postJson(route('attempts.heartbeat', $attempt), ['x' => ['y']]), 'presencia con arreglos');
        $this->assertNoServerError($this->get(route('attempts.show', $attempt)), 'volver a abrir el intento');

        // Una opción fuera de rango en el reactivo activo cuenta como respuesta
        // incorrecta (cero puntos), igual que avanzar sin responder (RF-EXA-031);
        // ninguna carga manipulada registra puntos ni responde otro reactivo.
        $this->assertLessThanOrEqual(1, $attempt->answers()->count());
        $this->assertSame(0, $attempt->answers()->where('points_awarded', '>', 0)->count());
        $this->assertSame(0, $attempt->answers()->where('exam_question_id', '!=', $questionId)->count());
        $this->assertSame('in_progress', $attempt->fresh()->status);

        $this->assertNoServerError($this->post(route('attempts.finish', $attempt)), 'terminar');
        $this->assertNoServerError($this->post(route('attempts.finish', $attempt)), 'terminar dos veces');
        $this->assertNoServerError(
            $this->post(route('attempts.answer', $attempt), ['exam_question_id' => $questionId, 'selected_option_index' => 1]),
            'responder después de terminar'
        );
        $this->assertSame(0, $attempt->answers()->where('points_awarded', '>', 0)->count());
    }

    /**
     * Responder después de que venció el tiempo no provoca un error 500.
     *
     * @return void
     */
    public function test_web_answer_after_time_limit_has_no_server_error(): void
    {
        [$exam, $student] = $this->examWithTwoQuestions();

        $start = $this->actingAs($student)->post(route('attempts.start', $exam))->assertRedirect();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $start->getCookie($cookie)->getValue());

        $attempt = StudentAttempt::query()->where('exam_id', $exam->id)->firstOrFail();
        $questionId = (int) $attempt->question_sequence_payload[0];

        $this->travel(10)->minutes();

        $this->assertNoServerError(
            $this->post(route('attempts.answer', $attempt), ['exam_question_id' => $questionId, 'selected_option_index' => 1]),
            'respuesta tardía'
        );
        $this->assertNoServerError($this->get(route('attempts.show', $attempt)), 'abrir intento vencido');
    }

    /**
     * Las respuestas manipuladas en la API no provocan un error 500.
     *
     * @return void
     */
    public function test_api_attempt_rejects_manipulated_answers_without_server_error(): void
    {
        [$exam, $student, $foreignQuestionId] = $this->examWithTwoQuestions();
        Sanctum::actingAs($student);

        $this->assertNoServerError(
            $this->postJson('/api/v1/exams/take', ['exam_id' => $exam->id, 'device_fingerprint' => ['x']]),
            'iniciar con huella como arreglo',
        );
        $this->postJson('/api/v1/exams/take', ['exam_id' => $exam->id])->assertSuccessful();

        $attempt = StudentAttempt::query()->where('exam_id', $exam->id)->firstOrFail();
        $questionId = (int) $attempt->question_sequence_payload[0];

        foreach ($this->manipulatedAnswers($questionId, $foreignQuestionId) as $case => $payload) {
            $this->assertNoServerError($this->postJson("/api/v1/exams/{$exam->id}/answers", $payload), "API responder: {$case}");
        }

        $this->assertNoServerError($this->postJson("/api/v1/exams/{$exam->id}/incidents", ['incident_type' => ['x']]), 'API incidente con arreglo');
        $this->assertSame('in_progress', $attempt->fresh()->status);
    }

    /**
     * Comprueba que la respuesta no sea un error del servidor.
     *
     * @param TestResponse $response Respuesta recibida.
     * @param string $case Caso probado.
     * @return void
     */
    private function assertNoServerError(TestResponse $response, string $case): void
    {
        $this->assertLessThan(500, $response->getStatusCode(), "Error del servidor en el caso: {$case}");
    }

    /**
     * Arma un examen publicado con dos reactivos y un reactivo de otro examen.
     *
     * @return array{0: Exam, 1: User, 2: int}
     */
    private function examWithTwoQuestions(): array
    {
        $teacher = $this->createUser('teacher');
        $student = $this->createUser('student');

        $group = Group::create([
            'teacher_id' => $teacher->id,
            'name' => 'Grupo robustez',
            'access_folio' => 'ROBUST01',
            'is_closed' => false,
        ]);
        $group->students()->attach($student->id, ['joined_at' => now()]);

        $exam = $this->publishedExam($teacher, 'Examen robustez');
        $exam->groups()->attach($group->id);
        $this->addQuestions($teacher, $exam, 2);

        $foreignExam = $this->publishedExam($teacher, 'Examen ajeno');
        $foreignQuestionId = $this->addQuestions($teacher, $foreignExam, 1);

        return [$exam, $student, $foreignQuestionId];
    }

    /**
     * Crea un examen publicado con ventana abierta.
     *
     * @param User $teacher Docente propietario.
     * @param string $title Título del examen.
     * @return Exam
     */
    private function publishedExam(User $teacher, string $title): Exam
    {
        return Exam::create([
            'teacher_id' => $teacher->id,
            'title' => $title,
            'grading_scale' => '0-10',
            'randomize_question_order' => false,
            'result_visibility_mode' => 'final_score',
            'require_webcam' => false,
            'max_allowed_incidents' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(2),
            'share_token' => bin2hex(random_bytes(8)),
            'is_published' => true,
        ]);
    }

    /**
     * Agrega reactivos de opción múltiple al examen.
     *
     * @param User $teacher Docente propietario.
     * @param Exam $exam Examen.
     * @param int $count Número de reactivos.
     * @return int Identificador del último reactivo del examen creado.
     */
    private function addQuestions(User $teacher, Exam $exam, int $count): int
    {
        $section = ExamSection::create([
            'exam_id' => $exam->id,
            'title' => 'Única',
            'question_type' => 'multiple_choice',
            'requested_quantity' => $count,
            'sort_order' => 0,
        ]);

        $lastId = 0;

        for ($order = 0; $order < $count; $order++) {
            $item = MultipleChoiceItem::create([
                'options_payload' => [['index' => 0, 'text' => 'A'], ['index' => 1, 'text' => 'B']],
                'correct_option_index' => 1,
            ]);

            $question = Question::create([
                'teacher_id' => $teacher->id,
                'title' => "Reactivo {$exam->id}-{$order}",
                'stem' => "¿Cuál es correcta en el reactivo {$order}?",
                'question_type' => 'multiple_choice',
                'default_points' => 10,
                'default_time_seconds' => 60,
                'questionable_type' => MultipleChoiceItem::class,
                'questionable_id' => $item->id,
            ]);

            $lastId = ExamQuestion::create([
                'exam_id' => $exam->id,
                'exam_section_id' => $section->id,
                'question_id' => $question->id,
                'time_limit_seconds' => 60,
                'points_weight' => 100 / $count,
                'sort_order' => $order,
            ])->id;
        }

        return $lastId;
    }

    /**
     * Crea una cuenta activa del rol indicado.
     *
     * @param string $role Rol de la cuenta.
     * @return User
     */
    private function createUser(string $role): User
    {
        return User::create([
            'role' => $role,
            'first_name' => $role === 'teacher' ? 'Laura' : 'Luis',
            'last_name' => $role === 'teacher' ? 'Martínez' : 'Gómez',
            'email' => uniqid("{$role}-", true) . '@example.test',
            'password' => 'Demo1234',
            'is_active' => true,
        ]);
    }
}
