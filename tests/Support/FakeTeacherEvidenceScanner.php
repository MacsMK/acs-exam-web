<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        FakeTeacherEvidenceScanner.php
 * Ubicación:      tests/Support/FakeTeacherEvidenceScanner.php
 * Requerimiento:  RF-AUT-001, RNF-SEG-007, ADR-057
 * Autor:          Carranza Ortiz Armando Balam
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Sustituye únicamente al servidor local de inspección de
 *                 comprobantes durante las pruebas HTTP y entrega vistas
 *                 previas o rechazos simulados.
 * ============================================================================
 */

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/** Sustituye únicamente al servidor local de inspección durante las pruebas HTTP. */
final class FakeTeacherEvidenceScanner
{
    public ?PromiseInterface $response = null;

    public static function install(): self
    {
        $fake = new self();
        $baseUrl = 'http://evidence-scanner:8080';
        config(['services.teacher_evidence.url' => $baseUrl]);
        Http::preventStrayRequests();
        Http::fake([$baseUrl.'/inspect' => $fake->inspect(...)]);

        return $fake;
    }

    public static function pdfPreview(): string
    {
        return file_get_contents(__DIR__.'/../Fixtures/teacher-evidence-preview.pdf');
    }

    public static function pngPreview(): string
    {
        return UploadedFile::fake()->image('preview.png', 8, 8)->get();
    }

    public static function originalPdf(string $filename = 'credencial.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, self::pdfPreview()."%original-del-docente\n");
    }

    private function inspect(Request $request): PromiseInterface
    {
        if ($this->response !== null) {
            return $this->response;
        }

        $isPdf = $request->hasHeader('Content-Type', 'application/pdf');

        return Http::response($isPdf ? self::pdfPreview() : self::pngPreview(), 200, [
            'Content-Type' => $isPdf ? 'application/pdf' : 'image/png',
            'X-Evidence-Inspection' => 'passed',
        ]);
    }
}
