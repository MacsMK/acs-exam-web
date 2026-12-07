<?php

use App\Support\ApiResponse;
use App\Support\ManipulatedInput;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active.user' => \App\Http\Middleware\EnsureUserIsActive::class,
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'teacher.verified' => \App\Http\Middleware\EnsureTeacherIsVerified::class,
            'teacher.plan_onboarded' => \App\Http\Middleware\EnsureTeacherPlanOnboarded::class,
        ]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
        $middleware->trimStrings(except: [
            'review_draft.*.notes',
            'starter_code', 'reference_solution',
            'items.*.starter_code', 'items.*.reference_solution',
        ]);
        // Un parámetro de consulta manipulado como arreglo no debe provocar un error 500 (ACT-WEB-066).
        $middleware->web(append: [
            \App\Http\Middleware\IgnoreArrayQueryParameters::class,
            // Dos envíos idénticos simultáneos de un formulario no se procesan dos veces (RNF-CON-003).
            \App\Http\Middleware\PreventConcurrentDuplicateSubmissions::class,
        ]);
        // Encabezados contra clickjacking y detección de tipo de contenido (ACT-WEB-067).
        $middleware->append(\App\Http\Middleware\SetSecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $dontFlash = [
            'current_password',
            'password',
            'password_confirmation',
            'card_number',
            'card_cvv',
            'card_expiry',
        ];

        $exceptions->dontFlash($dontFlash);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Toda excepción no capturada bajo api/* respeta la envoltura
        // uniforme de la API v1 (MPM-V3 §6.5.2), no el formato nativo de
        // Laravel para 422/401/403/404/500 — ver App\Support\ApiResponse.
        // Un identificador fuera del rango de BIGINT (por ejemplo, un número
        // de 20 dígitos en la URL) o con texto no numérico llega a PostgreSQL
        // como valor inválido (SQLSTATE 22003 o 22P02). No corresponde a
        // ningún registro: responde 404 en lugar de un error 500.
        $exceptions->render(function (QueryException $e, Request $request) {
            if (! in_array((string) $e->getCode(), ['22003', '22P02'], true)) {
                return null;
            }

            if ($request->is('api/*')) {
                return ApiResponse::error('Recurso no encontrado.', 404);
            }

            return response()->view('errors.404', [], 404);
        });

        // Tras una validación fallida en la web, un arreglo en un campo que
        // no espera arreglos no regresa al formulario como dato anterior.
        $exceptions->render(function (ValidationException $e, Request $request) use ($dontFlash) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return redirect($e->redirectTo ?? url()->previous())
                ->withInput(ManipulatedInput::flashableInput($request, $e, $dontFlash))
                ->withErrors($e->errors(), $request->input('_error_bag', $e->errorBag));
        });

        // Un campo enviado como arreglo en una petición manipulada responde
        // 400 (página institucional o envoltura de la API) en lugar de 500.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ManipulatedInput::caused($e, $request)) {
                return null;
            }

            if ($request->is('api/*')) {
                return ApiResponse::error('Los datos enviados no tienen el formato esperado.', 400);
            }

            return response()->view('errors.400', [], 400);
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::fromException($e);
        });
    })->create();
