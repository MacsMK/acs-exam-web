<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ReadableProfilePhoto.php
 * Ubicación:      app/Rules/ReadableProfilePhoto.php
 * Requerimiento:  RF-AUT-008, RF-AUT-014, RNF-SEG-007
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 28/11/2026
 * Descripción:    Regla de validación que confirma que la fotografía de
 *                 perfil es una imagen JPEG o PNG legible y completa, con GD
 *                 o Imagick, antes de guardarla en el disco privado.
 * ============================================================================
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickException;

final class ReadableProfilePhoto implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $path = $value instanceof UploadedFile ? $value->getRealPath() : false;
        $info = $path ? @getimagesize($path) : false;

        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            $fail('La fotografía debe ser una imagen JPG o PNG legible.');

            return;
        }

        if ($info[2] === IMAGETYPE_JPEG && ! $this->hasJpegEndMarker($value->get())) {
            $fail('La fotografía no se puede leer. Selecciona una imagen JPG o PNG completa.');

            return;
        }

        // GD decodifica el mapa de píxeles en memoria. Usar la caché de disco de
        // ImageMagick para las fotos grandes si está disponible en la instalación.
        if ($info[0] * $info[1] > 16_000_000 || ! extension_loaded('gd')) {
            if (! class_exists(Imagick::class)) {
                $fail('La resolución de la fotografía supera la capacidad de procesamiento. Reduce sus dimensiones.');

                return;
            }

            try {
                $format = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpeg';
                $image = new Imagick($format.':'.$path);
                $image->getImageSignature();

                return;
            } catch (ImagickException) {
                $fail('La fotografía no se puede leer. Selecciona una imagen JPG o PNG completa.');

                return;
            }
        }

        $image = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if ($image === false) {
            $fail('La fotografía no se puede leer. Selecciona una imagen JPG o PNG completa.');
        }
    }

    /**
     * Un JPEG puede contener una miniatura con su propio marcador final y
     * capturas de cámara con datos tras la imagen. Recorremos los segmentos
     * hasta el marcador real para evitar que GD repare una foto incompleta.
     */
    private function hasJpegEndMarker(string $bytes): bool
    {
        $length = strlen($bytes);
        $offset = 2; // SOI, ya reconocido por getimagesize.
        while ($offset < $length && ($marker = strpos($bytes, "\xff", $offset)) !== false) {
            $offset = $marker + strspn($bytes, "\xff", $marker);
            if ($offset >= $length) {
                return false;
            }
            $code = ord($bytes[$offset++]);
            if ($code === 0xd9) {
                return true;
            }
            // Byte escapado (FF 00), TEM y marcadores de reinicio sin longitud.
            if ($code === 0 || $code === 1 || ($code >= 0xd0 && $code <= 0xd8)) {
                continue;
            }
            if ($offset + 2 > $length) {
                return false;
            }
            $segmentLength = (ord($bytes[$offset]) << 8) | ord($bytes[$offset + 1]);
            if ($segmentLength < 2) {
                return false;
            }
            $offset += $segmentLength;
        }

        return false;
    }
}
