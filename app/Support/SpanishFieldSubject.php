<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SpanishFieldSubject.php
 * Ubicación:      app/Support/SpanishFieldSubject.php
 * Requerimiento:  RNF-SEG-010
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Antepone el artículo al nombre de un campo para las
 *                 plantillas «El [nombre del campo] …» de la Tabla 18 del
 *                 MPW-V3 (§8.11): «El correo electrónico», «La contraseña».
 *                 Los nombres en plural conservan «El campo apellidos» para
 *                 que la concordancia del verbo siga siendo correcta. La
 *                 misma regla está en public/js/form-validation.js.
 * ============================================================================
 */

namespace App\Support;

/**
 * Sujeto de los mensajes de validación en español.
 *
 * @package App\Support
 */
final class SpanishFieldSubject
{
    /** Palabras terminadas en «s» que son singulares. */
    private const SINGULAR_ENDING_IN_S = ['mes', 'país', 'interés', 'análisis', 'tesis', 'cvv', 'estatus', 'énfasis', 'virus'];

    /** Palabras femeninas que no terminan en «a», «ión», «dad», «tad», «tud» ni «umbre». */
    private const FEMININE = [
        'clave', 'llave', 'imagen', 'parte', 'fuente', 'frase', 'base', 'red', 'clase', 'sede', 'calle',
        'noche', 'tarde', 'nube', 'ley', 'vez', 'voz', 'luz', 'serie', 'especie', 'señal',
    ];

    /** Palabras masculinas terminadas en «a». */
    private const MASCULINE_ENDING_IN_A = [
        'tema', 'sistema', 'problema', 'programa', 'día', 'mapa', 'idioma', 'esquema', 'clima', 'diagrama',
        'planeta', 'poema',
    ];

    /**
     * Devuelve el nombre del campo con su artículo: «El título», «La versión»
     * o, si el nombre está en plural, «El campo apellidos».
     *
     * @param string $name Nombre del campo en minúsculas.
     * @return string
     */
    public static function for(string $name): string
    {
        $name = trim($name);
        $head = mb_strtolower((string) strtok($name, ' '));

        if (str_ends_with($head, 's') && ! in_array($head, self::SINGULAR_ENDING_IN_S, true)) {
            return 'El campo '.$name;
        }

        $feminine = in_array($head, self::FEMININE, true)
            || (str_ends_with($head, 'a') && ! in_array($head, self::MASCULINE_ENDING_IN_A, true))
            || preg_match('/(ión|dad|tad|tud|umbre)$/u', $head) === 1;

        return ($feminine ? 'La ' : 'El ').$name;
    }
}
