<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SpanishValidator.php
 * Ubicación:      app/Validation/SpanishValidator.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Validador que resuelve el marcador «:Articulo :attribute»
 *                 de los mensajes en español con el artículo del campo
 *                 («El título», «La contraseña»), conforme a las plantillas
 *                 de la Tabla 18 del MPW-V3 (§8.11).
 * ============================================================================
 */

namespace App\Validation;

use App\Support\SpanishFieldSubject;
use Illuminate\Validation\Validator;

/**
 * Validador con concordancia del artículo en los mensajes.
 *
 * @package App\Validation
 */
class SpanishValidator extends Validator
{
    /**
     * Sustituye «:Articulo :attribute» antes de los demás marcadores.
     *
     * @param string $message
     * @param string $attribute
     * @param string $rule
     * @param array<int, mixed> $parameters
     * @return string
     */
    public function makeReplacements($message, $attribute, $rule, $parameters)
    {
        if (str_contains($message, ':Articulo :attribute')) {
            $message = str_replace(
                ':Articulo :attribute',
                SpanishFieldSubject::for($this->getDisplayableAttribute($attribute)),
                $message
            );
        }

        return parent::makeReplacements($message, $attribute, $rule, $parameters);
    }
}
