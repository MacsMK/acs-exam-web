<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        api.php
 * Ubicación:      routes/api.php
 * Requerimiento:  RF-AUT-002..011, RF-GRU-007..019, RF-EXA-026..054,
 *                 RF-REP-003..013
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    API v1 consumida por la app móvil acs-exam-mobile
 *                 (Sanctum). Contrato alineado 1:1 contra ApiEndpoints
 *                 (acs-exam-mobile, lib/core/network/api_endpoints.dart,
 *                 MPM-V3 Tabla 12) — ver docs/04_DECISIONES_ADR.md para el
 *                 detalle de cada punto que estaba "pendiente de confirmación
 *                 con el equipo backend" (DE-03) y cómo se resolvió del lado
 *                 del servidor.
 * ============================================================================
 */

use App\Http\Controllers\Api\V1\AttemptController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\ExamController;
use App\Http\Controllers\Api\V1\GradeController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\PrivacyController;
use App\Http\Controllers\QuestionFileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('auth/register/teacher', [AuthController::class, 'registerTeacher'])
        ->middleware('throttle:10,1')
        ->name('auth.register.teacher');
    Route::post('auth/register/student', [AuthController::class, 'registerStudent'])->name('auth.register.student');
    // Límite de intentos por IP: el código 2FA tiene solo 6 dígitos y se
    // localiza sin identificador de usuario, así que sin tope se podría
    // adivinar por fuerza bruta.
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('auth.login');
    Route::post('auth/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:20,1')->name('auth.two-factor');
    Route::post('auth/two-factor/resend', [AuthController::class, 'resendTwoFactor'])->middleware('throttle:10,1')->name('auth.two-factor.resend');

    // Aviso de privacidad vigente para quien aún no tiene sesión (RF-AUT-011:
    // consultarlo antes de registrarse). Solo lectura; ver ADR-034.
    Route::get('privacy-notice/current', [PrivacyController::class, 'current'])->name('privacy.current');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('privacy-notice', [PrivacyController::class, 'show'])->name('privacy.show');
        Route::post('privacy-notice/accept', [PrivacyController::class, 'accept'])->name('privacy.accept');

        Route::middleware('teacher.verified')->group(function (): void {
            Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
            Route::post('groups/join', [GroupController::class, 'join'])->name('groups.join');
            Route::post('groups/verify', [GroupController::class, 'verify'])->name('groups.verify');
            Route::get('groups/{group}/students', [GroupController::class, 'students'])->name('groups.students');
            Route::post('groups/{group}/leave', [GroupController::class, 'leave'])->name('groups.leave');

            Route::get('exams', [ExamController::class, 'index'])->name('exams.index');
            Route::get('exams/{exam}/progress', [ExamController::class, 'progress'])->name('exams.progress');
            Route::post('exams/take', [AttemptController::class, 'take'])->name('exams.take');
            Route::post('exams/{exam}/answers', [AttemptController::class, 'answers'])->name('exams.answers');
            Route::post('exams/{exam}/incidents', [AttemptController::class, 'incidents'])->name('exams.incidents');
            // Imagen y PDF de la pregunta (RF-BAN-012, RF-BAN-013, ACT-WEB-026)
            Route::get('questions/{question}/files/{kind}', QuestionFileController::class)
                ->whereNumber('question')
                ->whereIn('kind', ['image', 'pdf'])
                ->name('questions.file');

            Route::get('grades', [GradeController::class, 'index'])->name('grades.index');
            Route::get('grades/statistics', [GradeController::class, 'statistics'])->name('grades.statistics');
            Route::get('grades/{attempt}', [GradeController::class, 'show'])->whereNumber('attempt')->name('grades.show');
            Route::get('grades/{attempt}/review', [GradeController::class, 'review'])->whereNumber('attempt')->name('grades.review');
        });

        Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
    });
});
