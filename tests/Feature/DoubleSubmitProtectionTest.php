<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        DoubleSubmitProtectionTest.php
 * Ubicación:      tests/Feature/DoubleSubmitProtectionTest.php
 * Requerimiento:  RNF-CON-003, RF-AUT-001, RF-AUT-002, RF-GRU-001, RF-EXA-031
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.1.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que un envío repetido (doble clic, botón Atrás o
 *                 dos peticiones simultáneas) no rompa la página: el registro
 *                 que pierde la carrera responde como correo duplicado, el
 *                 reenvío de una respuesta del examen web regresa al reactivo
 *                 vigente, las páginas 409, 419 y 429 se muestran en español
 *                 y los layouts cargan la protección contra doble envío.
 *                 v1.1.0: el alta repetida de un examen no crea un segundo
 *                 registro y espera al envío idéntico en curso; las acciones
 *                 de alternar y las validaciones fallidas no se repiten.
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
use App\Http\Middleware\PreventConcurrentDuplicateSubmissions;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DoubleSubmitProtectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * El segundo registro con el mismo correo ya pasó la validación cuando el
     * primero lo inserta: debe responder como duplicado y no como error 500.
     *
     * @return void
     */
    public function test_the_registration_that_loses_the_race_answers_as_a_duplicate_email(): void
    {
        $data = [
            'first_name' => 'Ana',
            'last_name' => 'Ruiz',
            'email' => 'ana.ruiz@example.test',
            'password' => 'Demo1234',
        ];

        app(AuthService::class)->register($data, 'student');

        try {
            app(AuthService::class)->register($data, 'student');
            $this->fail('El segundo registro con el mismo correo debió rechazarse.');
        } catch (ValidationException $e) {
            $this->assertSame(['Este correo electrónico ya está registrado'], $e->errors()['email']);
        }

        $this->assertSame(1, User::query()->where('email', 'ana.ruiz@example.test')->count());
    }

    /**
     * Un doble clic en «Siguiente» reenvía el reactivo ya respondido: no se
     * guarda otra vez y el alumno continúa en el reactivo vigente.
     *
     * @return void
     */
    public function test_resending_an_answered_question_returns_to_the_active_question(): void
    {
        [$exam, $student] = $this->examWithTwoQuestions();

        $start = $this->actingAs($student)->post(route('attempts.start', $exam))->assertRedirect();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $start->getCookie($cookie)->getValue());

        $attempt = StudentAttempt::query()->where('exam_id', $exam->id)->firstOrFail();
        $firstQuestionId = (int) $attempt->question_sequence_payload[0];
        $payload = ['exam_question_id' => $firstQuestionId, 'selected_option_index' => 1];

        $this->post(route('attempts.answer', $attempt), $payload)
            ->assertRedirect(route('attempts.show', $attempt));

        $this->post(route('attempts.answer', $attempt), $payload)
            ->assertRedirect(route('attempts.show', $attempt))
            ->assertSessionHas('status', 'La pregunta enviada ya no corresponde al reactivo activo. Continúa con el reactivo actual.');

        $this->postJson(route('attempts.answer', $attempt), $payload)->assertStatus(409);

        $this->assertSame(1, $attempt->answers()->count());
        $this->assertSame('in_progress', $attempt->fresh()->status);
    }

    /**
     * Las respuestas 409, 419 y 429 usan la vista institucional en español.
     *
     * @return void
     */
    public function test_conflict_expired_and_throttled_pages_are_institutional(): void
    {
        $pages = [
            409 => 'La acción ya no está vigente',
            419 => 'La página expiró',
            429 => 'Demasiados intentos',
        ];

        foreach (array_keys($pages) as $status) {
            Route::get("/prueba-error-{$status}", fn () => abort($status));
        }

        foreach ($pages as $status => $title) {
            $this->get("/prueba-error-{$status}")
                ->assertStatus($status)
                ->assertSee($title)
                ->assertSee('Folio de incidente');
        }
    }

    /**
     * Las pantallas públicas y el panel cargan la protección contra doble envío.
     *
     * @return void
     */
    public function test_layouts_load_the_double_submit_guard(): void
    {
        $this->get(route('auth.login.show'))->assertOk()->assertSee('window.acodeSubmitGuard', false);

        $teacher = $this->createUser('teacher');
        $this->actingAs($teacher)->get(route('dashboard'))->assertSee('window.acodeSubmitGuard', false);
    }

    /**
     * El mismo formulario de alta enviado dos veces seguidas crea un solo examen
     * y el segundo envío llega al mismo destino con un aviso.
     *
     * @return void
     */
    public function test_repeated_exam_creation_is_applied_once(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();
        $before = Exam::query()->count();

        $first = $this->actingAs($teacher)->post(route('exams.store'), $this->examPayload('Examen repetido'));
        $second = $this->actingAs($teacher)->post(route('exams.store'), $this->examPayload('Examen repetido'));

        $first->assertRedirect();
        $second->assertRedirect($first->headers->get('Location'))
            ->assertSessionHas('status', PreventConcurrentDuplicateSubmissions::DUPLICATE_MESSAGE);
        $this->assertSame($before + 1, Exam::query()->count());
    }

    /**
     * Mientras un envío idéntico sigue en proceso, el repetido no se ejecuta.
     *
     * @return void
     */
    public function test_identical_submission_in_progress_is_not_processed_twice(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();
        $payload = $this->examPayload('Examen en curso');

        $inFlight = Request::create('/exams', 'POST', $payload);
        $inFlight->setUserResolver(fn (): User => $teacher);
        $lock = Cache::store('array')->lock('form-submission:' . PreventConcurrentDuplicateSubmissions::fingerprint($inFlight) . ':lock', 30);
        $this->assertTrue($lock->get());

        $before = Exam::query()->count();
        $this->actingAs($teacher)->post(route('exams.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('status', PreventConcurrentDuplicateSubmissions::DUPLICATE_MESSAGE);
        $this->assertSame($before, Exam::query()->count());

        $lock->release();
    }

    /**
     * Una validación fallida no se recuerda: el segundo envío vuelve a mostrar sus errores.
     *
     * @return void
     */
    public function test_failed_validation_is_evaluated_again(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();

        foreach ([1, 2] as $attempt) {
            $this->actingAs($teacher)->post(route('exams.store'), $this->examPayload(''))
                ->assertSessionHasErrors('title');
        }
    }

    /**
     * Datos válidos para el alta de un examen.
     *
     * @param string $title Título del examen.
     * @return array<string, int|string> Campos del formulario.
     */
    private function examPayload(string $title): array
    {
        return [
            'title' => $title,
            'description' => 'Prueba de envío repetido',
            'starts_at' => now()->addDay()->format('Y-m-d\\TH:i'),
            'ends_at' => now()->addDay()->addHours(2)->format('Y-m-d\\TH:i'),
            'grading_scale' => '0-10',
            'result_visibility_mode' => 'final_score',
            'max_allowed_incidents' => 3,
        ];
    }

    /**
     * Crea un examen publicado con dos reactivos de opción múltiple y un alumno inscrito.
     *
     * @return array{0: Exam, 1: User} Examen y alumno.
     */
    private function examWithTwoQuestions(): array
    {
        $teacher = $this->createUser('teacher');
        $student = $this->createUser('student');

        $group = Group::create([
            'teacher_id' => $teacher->id,
            'name' => 'Grupo doble envío',
            'access_folio' => 'DOBLE001',
            'is_closed' => false,
        ]);
        $group->students()->attach($student->id, ['joined_at' => now()]);

        $exam = Exam::create([
            'teacher_id' => $teacher->id,
            'title' => 'Examen doble envío',
            'grading_scale' => '0-10',
            'randomize_question_order' => false,
            'result_visibility_mode' => 'final_score',
            'require_webcam' => false,
            'max_allowed_incidents' => 3,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(2),
            'share_token' => bin2hex(random_bytes(8)),
            'is_published' => true,
        ]);
        $exam->groups()->attach($group->id);

        $section = ExamSection::create([
            'exam_id' => $exam->id,
            'title' => 'Única',
            'question_type' => 'multiple_choice',
            'requested_quantity' => 2,
            'sort_order' => 0,
        ]);

        foreach ([0, 1] as $order) {
            $item = MultipleChoiceItem::create([
                'options_payload' => [['index' => 0, 'text' => 'A'], ['index' => 1, 'text' => 'B']],
                'correct_option_index' => 1,
            ]);

            $question = Question::create([
                'teacher_id' => $teacher->id,
                'title' => "Reactivo {$order}",
                'stem' => "¿Cuál es correcta en el reactivo {$order}?",
                'question_type' => 'multiple_choice',
                'default_points' => 10,
                'default_time_seconds' => 60,
                'questionable_type' => MultipleChoiceItem::class,
                'questionable_id' => $item->id,
            ]);

            ExamQuestion::create([
                'exam_id' => $exam->id,
                'exam_section_id' => $section->id,
                'question_id' => $question->id,
                'time_limit_seconds' => 60,
                'points_weight' => 10,
                'sort_order' => $order,
            ]);
        }

        return [$exam, $student];
    }

    /**
     * Crea una cuenta activa del rol indicado.
     *
     * @param string $role Rol de la cuenta ('teacher' o 'student').
     * @return User Cuenta creada.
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
