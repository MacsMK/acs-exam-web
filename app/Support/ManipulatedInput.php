<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ManipulatedInput.php
 * Ubicación:      app/Support/ManipulatedInput.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 05/12/2026
 * Descripción:    Identifica los errores de tipo provocados por un campo que
 *                 llega como arreglo en una petición manipulada (por ejemplo,
 *                 title[] en lugar de title), para responder con la página
 *                 400 institucional o la envoltura de la API en lugar de un
 *                 error 500 (el error se sigue reportando en la bitácora), y
 *                 evita que un arreglo no esperado regrese al formulario
 *                 como dato anterior (old) después de una validación fallida.
 * ============================================================================
 */

namespace App\Support;

use ErrorException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use TypeError;

/**
 * Reconoce las fallas causadas por datos enviados con un tipo no esperado.
 */
final class ManipulatedInput
{
    /**
     * Indica si la excepción proviene de un arreglo recibido donde se esperaba texto.
     *
     * @param Throwable $e Excepción no capturada.
     * @param Request $request Petición en curso.
     * @return bool
     */
    public static function caused(Throwable $e, Request $request): bool
    {
        if (! ($e instanceof TypeError || $e instanceof ErrorException)) {
            return false;
        }

        $message = $e->getMessage();
        $isArrayError = str_contains($message, 'array given')
            || str_contains($message, 'Array to string conversion');

        if (! $isArrayError) {
            return false;
        }

        $oldInput = $request->hasSession() ? $request->session()->getOldInput() : [];

        return self::containsArray($request->all()) || self::containsArray($oldInput);
    }

    /**
     * Datos que regresan al formulario tras una validación fallida.
     *
     * Conserva el comportamiento de Laravel (se omiten los campos sensibles)
     * y descarta, en cualquier nivel, los arreglos en campos cuyas reglas
     * no esperan un arreglo, para que la vista no reciba una lista donde
     * espera texto.
     *
     * @param Request $request Petición en curso.
     * @param ValidationException $e Excepción de validación.
     * @param list<string> $dontFlash Campos que nunca regresan al formulario.
     * @return array<string, mixed>
     */
    public static function flashableInput(Request $request, ValidationException $e, array $dontFlash): array
    {
        $input = Arr::except($request->input(), $dontFlash);

        return self::withoutUnexpectedArrays($input, '', $e->validator->getRules());
    }

    /**
     * Quita, en cualquier nivel, los arreglos que las reglas no esperan.
     *
     * @param array<array-key, mixed> $values Datos de un nivel del formulario.
     * @param string $prefix Ruta en notación de puntos del nivel actual.
     * @param array<string, mixed> $rules Reglas del validador.
     * @return array<array-key, mixed>
     */
    private static function withoutUnexpectedArrays(array $values, string $prefix, array $rules): array
    {
        foreach ($values as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (self::expectsArray($path, $rules)) {
                $values[$key] = self::withoutUnexpectedArrays($value, $path, $rules);
            } else {
                unset($values[$key]);
            }
        }

        return $values;
    }

    /**
     * Indica si las reglas del formulario esperan un arreglo en la ruta.
     *
     * @param string $path Ruta del campo en notación de puntos.
     * @param array<string, mixed> $rules Reglas del validador.
     * @return bool
     */
    private static function expectsArray(string $path, array $rules): bool
    {
        foreach ($rules as $key => $fieldRules) {
            $segments = explode('.', (string) $key);

            for ($length = 1; $length < count($segments); $length++) {
                if (Str::is(implode('.', array_slice($segments, 0, $length)), $path)) {
                    return true;
                }
            }

            if (Str::is((string) $key, $path)) {
                foreach ((array) $fieldRules as $rule) {
                    if (is_string($rule) && ($rule === 'array' || Str::startsWith($rule, 'array:'))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Indica si algún valor de primer nivel es un arreglo.
     *
     * @param array<string, mixed> $input Datos de la petición o de la sesión.
     * @return bool
     */
    private static function containsArray(array $input): bool
    {
        foreach ($input as $value) {
            if (is_array($value)) {
                return true;
            }
        }

        return false;
    }
}
