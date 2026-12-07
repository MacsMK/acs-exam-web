<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        PreventConcurrentDuplicateSubmissions.php
 * Ubicación:      app/Http/Middleware/PreventConcurrentDuplicateSubmissions.php
 * Requerimiento:  RNF-CON-003
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 06/12/2026
 * Descripción:    Impide que un mismo formulario web enviado dos veces (dos
 *                 pestañas o peticiones repetidas fuera del navegador) se
 *                 procese dos veces. Los envíos idénticos del mismo usuario se
 *                 atienden uno a la vez. En las altas que no tienen clave
 *                 propia de idempotencia, si el primer envío terminó hace
 *                 menos de unos segundos, el repetido va al mismo destino sin
 *                 volver a ejecutarse, con lo que no se crean registros
 *                 dobles. Las acciones de alternar (activar y desactivar) se
 *                 siguen ejecutando cada vez.
 * ============================================================================
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exclusión mutua y repetición del resultado para envíos idénticos de formularios web.
 */
class PreventConcurrentDuplicateSubmissions
{
    /**
     * Aviso que acompaña al envío repetido.
     *
     * @var string
     */
    public const DUPLICATE_MESSAGE = 'Tu solicitud ya se había registrado; el envío repetido no se aplicó de nuevo.';

    /**
     * Altas que repiten el resultado del primer envío idéntico reciente.
     *
     * El alta de grupos no se incluye porque ya reconoce su reenvío con la
     * clave creation_key (ADR-064).
     *
     * @var list<string>
     */
    private const REPLAYABLE_ROUTES = [
        'admin.invitations.store',
        'admin.terms.store',
        'exams.questions.manual.store',
        'exams.sections.store',
        'exams.store',
        'groups.periods.store',
        'questions.batch.store',
        'questions.duplicate',
        'questions.import',
        'questions.paraphrase.store',
        'questions.store',
    ];

    /**
     * Segundos durante los que un envío idéntico se considera repetido.
     *
     * @var int
     */
    private const REPLAY_SECONDS = 3;

    /**
     * Segundos máximos de espera mientras se procesa el envío idéntico anterior.
     *
     * @var int
     */
    private const WAIT_SECONDS = 5;

    /**
     * Procesa el formulario una sola vez aunque llegue repetido.
     *
     * @param Request $request Solicitud HTTP entrante.
     * @param Closure(Request): Response $next Siguiente eslabón del pipeline.
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('teacher.verification.resubmit') && $request->user()?->role === 'teacher') {
            return $this->handleTeacherSubmission(
                $request,
                $next,
                'teacher-verification:resubmit:' . $request->user()->getKey(),
                'teacher.verification.status',
                'Ya se está procesando tu reenvío. Consulta el estado de tu solicitud en unos segundos',
            );
        }

        if ($request->routeIs('auth.register.teacher.store')) {
            $email = $request->input('email');
            if (! $request->hasSession() || ! is_string($email) || trim($email) === '') {
                return $next($request);
            }

            $registration = hash('sha256', $request->session()->getId() . ':' . mb_strtolower(trim($email)));

            return $this->handleTeacherSubmission(
                $request,
                $next,
                'teacher-verification:register:' . $registration,
                'auth.register.teacher.show',
                'Tu solicitud está en proceso. Continúa en la pestaña donde la enviaste',
            );
        }

        if ($request->isMethodSafe() || $request->expectsJson()) {
            return $next($request);
        }

        $key = 'form-submission:' . self::fingerprint($request);
        $store = self::store();
        $lock = $store->lock($key . ':lock', 30);

        try {
            $lock->block(self::WAIT_SECONDS);
        } catch (LockTimeoutException) {
            return redirect()->back()->with('status', self::DUPLICATE_MESSAGE);
        }

        try {
            $replayable = in_array($request->route()?->getName(), self::REPLAYABLE_ROUTES, true);
            $previousLocation = $replayable ? $store->get($key) : null;

            if (is_string($previousLocation)) {
                return redirect($previousLocation)->with('status', self::DUPLICATE_MESSAGE);
            }

            $response = $next($request);
            $location = $response->headers->get('Location');

            // Solo se recuerda un envío que terminó bien; una validación fallida se vuelve a evaluar.
            $failedValidation = $request->hasSession() && $request->session()->has('errors');

            if ($replayable && $response->isRedirection() && is_string($location) && ! $failedValidation) {
                $store->put($key, $location, now()->addSeconds(self::REPLAY_SECONDS));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function handleTeacherSubmission(
        Request $request,
        Closure $next,
        string $key,
        string $returnRoute,
        string $message,
    ): Response {
        // El análisis puede durar más que un envío ordinario. Un segundo archivo tampoco debe entrar en cola.
        $lease = (int) config('services.teacher_evidence.timeout') + 30;
        $lock = self::store()->lock($key, $lease);
        $response = $lock->get(fn (): Response => $next($request));
        if ($response !== false) {
            return $response;
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message], 409)
            : redirect()->route($returnRoute)->with('status', $message);
    }

    /**
     * Huella del envío: usuario (o sesión), método, ruta y contenido del formulario.
     *
     * @param Request $request Solicitud HTTP entrante.
     * @return string Hash SHA-1 del envío.
     */
    public static function fingerprint(Request $request): string
    {
        $identity = $request->user()?->getAuthIdentifier()
            ?? ($request->hasSession() ? $request->session()->getId() : $request->ip());

        $files = array_map(
            fn (UploadedFile $file): string => $file->getClientOriginalName() . ':' . $file->getSize(),
            array_filter(Arr::flatten($request->allFiles()), fn (mixed $file): bool => $file instanceof UploadedFile),
        );

        return sha1(implode('|', [
            (string) $identity,
            $request->method(),
            $request->path(),
            (string) json_encode(Arr::except($request->input(), ['_token'])),
            (string) json_encode(array_values($files)),
        ]));
    }

    /**
     * Almacén de bloqueos: el de archivos en ejecución normal y el de memoria en pruebas.
     *
     * @return Repository
     */
    private static function store(): Repository
    {
        return Cache::store(config('cache.default') === 'array' ? 'array' : 'file');
    }
}
