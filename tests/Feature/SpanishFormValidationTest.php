<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        SpanishFormValidationTest.php
 * Ubicación:      tests/Feature/SpanishFormValidationTest.php
 * Requerimiento:  N/A (MPW-V3 §8.11, mensajes de validación en español)
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.1
 * Fecha Creación: 07/12/2026
 * Descripción:    Verifica que los formularios con restricciones HTML5 se
 *                 marquen con data-validation-es y que los layouts carguen
 *                 una sola vez public/js/form-validation.js, para que el
 *                 navegador no muestre sus mensajes en otro idioma.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpanishFormValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Las pantallas públicas con formulario cargan la validación en español una sola vez.
     *
     * @return void
     */
    public function test_guest_forms_use_spanish_validation(): void
    {
        foreach (['auth.login.show', 'password.request'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('data-validation-es', $html, $route);
            $this->assertSame(1, substr_count($html, 'js/form-validation.js'), $route);
        }
    }

    /**
     * Las pantallas autenticadas con formulario cargan la validación en español una sola vez.
     *
     * @return void
     */
    public function test_authenticated_forms_use_spanish_validation(): void
    {
        $teacher = User::factory()->teacher()->create();

        $html = $this->actingAs($teacher)->get(route('groups.create'))->assertOk()->getContent();

        $this->assertStringContainsString('data-validation-es', $html);
        $this->assertSame(1, substr_count($html, 'js/form-validation.js'));
    }

    /**
     * Ninguna vista Blade deja un formulario con restricciones HTML5 sin marcar.
     *
     * @return void
     */
    public function test_every_constrained_form_is_marked(): void
    {
        $pattern = '/\brequired\b|type="(?:email|number|tel|url)"|\b(?:min|max|pattern|minlength|maxlength)="/';
        $unmarked = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/<form\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/form>/s', $source, $forms, PREG_SET_ORDER);
            foreach ($forms as $form) {
                if (preg_match($pattern, $form[2]) && ! str_contains($form[1], 'data-validation-es')
                    && ! str_contains($form[1], 'novalidate')) {
                    $unmarked[] = $file->getFilename();
                }
            }
        }

        $this->assertSame([], array_values(array_unique($unmarked)));
    }

    /**
     * Las vistas con validación propia se marcan para que no se muestren dos mensajes por campo.
     *
     * @return void
     */
    public function test_views_with_their_own_validation_are_excluded_from_the_generic_messages(): void
    {
        $pattern = '/addEventListener\([\'"]invalid|x-on:invalid|@invalid/';
        $unmarked = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match($pattern, $source) && ! str_contains($source, 'data-validation-propia')) {
                $unmarked[] = $file->getFilename();
            }
        }

        $this->assertSame([], $unmarked);
        $this->assertStringContainsString('data-validation-propia', $this->get(route('auth.register.teacher.show'))->assertOk()->getContent());
    }

    /**
     * Los mensajes generales usan el artículo del campo (MPW-V3 §8.11, Tabla 18).
     *
     * @return void
     */
    public function test_generic_messages_follow_the_manual_templates(): void
    {
        $messages = \Illuminate\Support\Facades\Validator::make(
            ['title' => 'abcde', 'password' => 'Clave2026', 'password_confirmation' => 'Otra2026', 'last_name' => 'x', 'email' => 'correo'],
            ['title' => 'max:2', 'password' => 'confirmed', 'last_name' => 'min:3', 'email' => 'email', 'description' => 'required'],
        )->errors();

        $this->assertSame('El título no debe exceder los 2 caracteres', $messages->first('title'));
        $this->assertSame('Los campos contraseña y confirmar contraseña deben coincidir', $messages->first('password'));
        $this->assertSame('El campo apellidos debe tener al menos 3 caracteres', $messages->first('last_name'));
        $this->assertSame('El correo electrónico no tiene un formato válido', $messages->first('email'));
        $this->assertSame('El campo descripción es obligatorio', $messages->first('description'));
    }
}
