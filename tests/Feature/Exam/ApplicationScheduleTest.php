<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ApplicationScheduleTest.php
 * Ubicación:      tests/Feature/Exam/ApplicationScheduleTest.php
 * Requerimiento:  RF-EXA-016, RF-EXA-017
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Verifica la programación propia de cada aplicación: queda
 *                 dentro de la común, decide cuándo puede iniciar cada grupo y
 *                 el aviso de apertura llega al grupo a su hora (DE-03,
 *                 acuerdo del 07/12/2026).
 * ============================================================================
 */

namespace Tests\Feature\Exam;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use App\Services\AttemptService;
use App\Services\ExamNotificationService;
use App\Services\StudentExamAvailability;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApplicationScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private Exam $exam;
    private Group $early;
    private Group $late;
    private User $earlyStudent;
    private User $lateStudent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);

        $this->teacher = User::factory()->teacher()->create();
        $this->early = Group::create(['teacher_id' => $this->teacher->id, 'name' => 'Grupo A', 'access_folio' => 'APLIC0A']);
        $this->late = Group::create(['teacher_id' => $this->teacher->id, 'name' => 'Grupo B', 'access_folio' => 'APLIC0B']);
        $this->earlyStudent = User::factory()->student()->create();
        $this->lateStudent = User::factory()->student()->create();
        $this->early->students()->attach($this->earlyStudent, ['joined_at' => now()]);
        $this->late->students()->attach($this->lateStudent, ['joined_at' => now()]);

        $this->exam = Exam::create([
            'teacher_id' => $this->teacher->id, 'title' => 'Examen por aplicación', 'grading_scale' => '0-10',
            'randomize_question_order' => false, 'result_visibility_mode' => 'final_score', 'require_webcam' => false,
            'max_allowed_incidents' => 3, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(4),
            'share_token' => 'aplicacion', 'is_published' => true,
        ]);
        $this->exam->groups()->attach([$this->early->id, $this->late->id]);
        DB::table('acs_exam_group')->where('exam_id', $this->exam->id)->where('group_id', $this->late->id)
            ->update(['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
    }

    /**
     * Cada grupo usa su programación efectiva, acotada por la común.
     *
     * @return void
     */
    public function test_each_application_uses_its_own_schedule(): void
    {
        $attempts = app(AttemptService::class);

        $this->assertSame(Exam::STATUS_ACTIVE, $attempts->examWindowState($this->exam->forGroup($this->early->id)));
        $this->assertSame(Exam::STATUS_SCHEDULED, $attempts->examWindowState($this->exam->forGroup($this->late->id)));
        $this->assertTrue($this->exam->forGroup($this->late->id)->ends_at->lt($this->exam->ends_at));

        $availability = app(StudentExamAvailability::class);
        $this->assertSame(Exam::STATUS_ACTIVE, $availability->forExam($this->exam, $this->earlyStudent)['state']);
        $this->assertSame(Exam::STATUS_SCHEDULED, $availability->forExam($this->exam, $this->lateStudent)['state']);

        $this->expectException(DomainException::class);
        $attempts->startOrResumeAttempt($this->exam, $this->lateStudent);
    }

    /**
     * El cierre del examen por el docente también cierra la aplicación con horario propio.
     *
     * @return void
     */
    public function test_closing_the_exam_closes_every_application(): void
    {
        $this->travel(90)->minutes();
        $attempts = app(AttemptService::class);
        $this->assertSame(Exam::STATUS_ACTIVE, $attempts->examWindowState($this->exam->fresh()->forGroup($this->late->id)));

        $this->exam->update(['ends_at' => now()]);
        $this->assertSame(Exam::STATUS_CLOSED, $attempts->examWindowState($this->exam->fresh()->forGroup($this->late->id)));
    }

    /**
     * El aviso de apertura llega a cada grupo cuando abre su propia aplicación.
     *
     * @return void
     */
    public function test_opening_notice_is_sent_per_application(): void
    {
        $service = app(ExamNotificationService::class);
        $service->examOpened($this->exam);

        $this->travel(61)->minutes();
        $this->assertSame(1, $service->dispatchDue()['opened']);
        $this->assertSame(0, $service->dispatchDue()['opened']);
        $this->assertSame(1, AuditLog::where('action', ExamNotificationService::ACTION_APPLICATION_OPENED)->count());
    }
}
