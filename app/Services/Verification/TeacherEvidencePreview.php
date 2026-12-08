<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TeacherEvidencePreview.php
 * Ubicación:      app/Services/Verification/TeacherEvidencePreview.php
 * Requerimiento:  RF-AUT-001, RF-ADM-019, RNF-SEG-007, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Inspección privada del comprobante docente antes de crear o
 *                 reabrir el expediente: antivirus, conversión a imagen y
 *                 filtro visual en el analizador local; solo guarda y muestra
 *                 la vista previa que este produce.
 * ============================================================================
 */

namespace App\Services\Verification;

use App\Rules\TeacherVerificationDocument;
use finfo;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\File;

/** Solo el analizador privado puede producir los bytes que se guardan y muestran. */
final readonly class TeacherEvidencePreview
{
    private const MAX_PREVIEW_BYTES = 16 * 1024 * 1024;

    private const UNAVAILABLE = 'No se pudo analizar el comprobante de acreditación docente. Inténtalo de nuevo';

    private function __construct(
        public string $contents,
        public string $mime,
        public string $originalName,
    ) {
    }

    public static function inspect(File $document): self
    {
        $mime = $document->getMimeType();
        if (TeacherVerificationDocument::storageExtension($mime) === null
            || $document->getSize() > TeacherVerificationDocument::MAX_KIB * 1024) {
            throw self::error(TeacherVerificationDocument::FORMAT_MESSAGE);
        }

        try {
            $response = Http::baseUrl(config('services.teacher_evidence.url'))
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(config('services.teacher_evidence.timeout'))
                ->withBody($document->getContent(), $mime)
                ->post('/inspect');
        } catch (ConnectionException) {
            throw self::error(self::UNAVAILABLE, 503);
        }

        if ($response->status() === 422) {
            $message = match ($response->json('reason')) {
                'malware' => 'El comprobante de acreditación docente fue bloqueado por seguridad. Adjunta otro archivo',
                'explicit' => 'El comprobante de acreditación docente no superó la revisión de contenido. Adjunta otro archivo',
                'unreadable' => 'No se pudo leer el comprobante de acreditación docente. Adjunta un PDF sin contraseña o una imagen legible',
                default => throw self::error(self::UNAVAILABLE, 503),
            };
            throw self::error($message);
        }

        $previewMime = $mime === 'application/pdf' ? 'application/pdf' : 'image/png';
        if (! $response->ok() || $response->header('X-Evidence-Inspection') !== 'passed'
            || $response->header('Content-Type') !== $previewMime) {
            throw self::error(self::UNAVAILABLE, 503);
        }

        $contents = Utils::copyToString($response->toPsrResponse()->getBody(), self::MAX_PREVIEW_BYTES + 1);
        if ($contents === '' || strlen($contents) > self::MAX_PREVIEW_BYTES
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== $previewMime) {
            throw self::error(self::UNAVAILABLE, 503);
        }

        return new self(
            $contents,
            $previewMime,
            $document instanceof UploadedFile ? $document->getClientOriginalName() : $document->getFilename(),
        );
    }

    private static function error(string $message, int $status = 422): ValidationException
    {
        return ValidationException::withMessages(['verification_document' => [$message]])->status($status);
    }
}
