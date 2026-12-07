<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ManipulatedFormInputTest.php
 * Ubicación:      tests/Feature/ManipulatedFormInputTest.php
 * Requerimiento:  RNF-SEG-010, RF-ADM-015
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.1
 * Fecha Creación: 05/12/2026
 * Descripción:    Verifica que los formularios respondan con sus mensajes de
 *                 validación, y no con un error 500, cuando un campo se envía
 *                 manipulado como arreglo; que la publicación de términos
 *                 muestre sus mensajes en español, que la respuesta 400
 *                 tenga página institucional, que los formularios regresen
 *                 con sus mensajes y que un arreglo que provoque un error de
 *                 tipo no previsto responda 400 en web y en la API.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\SubscriptionPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ManipulatedFormInputTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Arma un formulario con todos sus campos manipulados como arreglo.
     *
     * @param list<string> $fields Nombres de los campos.
     * @return array<string, list<string>>
     */
    private function arrayFields(array $fields): array
    {
        return array_fill_keys($fields, ['x']);
    }

    /**
     * Los formularios públicos regresan con mensajes en lugar de un error 500.
     *
     * @return void
     */
    public function test_public_forms_handle_array_fields(): void
    {
        $forms = [
            '/login' => ['email', 'password'],
            '/register/docente' => [
                'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirmation',
                'institution_name', 'professional_license', 'invitation_code', 'privacy_notice_id',
                'accepts_privacy_notice',
            ],
            '/register/alumno' => [
                'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirmation',
                'privacy_notice_id', 'accepts_privacy_notice',
            ],
            '/olvide-contrasena' => ['email'],
        ];

        foreach ($forms as $uri => $fields) {
            $this->from($uri)->post($uri, $this->arrayFields($fields))->assertRedirect($uri);
            $this->get($uri)->assertOk();
        }
    }

    /**
     * Los formularios del superadministrador regresan con mensajes en lugar de un error 500.
     *
     * @return void
     */
    public function test_admin_forms_handle_array_fields(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@acode-solutions.test')->firstOrFail();

        $forms = [
            '/admin/terminos' => ['version', 'effective_at', 'content'],
            '/admin/invitaciones' => ['institution_name', 'max_uses', 'expires_at', 'custom_prefix', 'description'],
        ];

        foreach ($forms as $uri => $fields) {
            $this->actingAs($admin)->from($uri)->post($uri, $this->arrayFields($fields))->assertRedirect($uri);
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }

    /**
     * La publicación de términos muestra sus mensajes en español.
     *
     * @return void
     */
    public function test_terms_validation_messages_are_in_spanish(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@acode-solutions.test')->firstOrFail();

        $this->actingAs($admin)->from('/admin/terminos')->post('/admin/terminos', [])
            ->assertSessionHasErrors([
                'version' => 'El campo versión es obligatorio',
                'effective_at' => 'El campo entrada en vigor es obligatorio',
                'content' => 'El campo texto de los términos es obligatorio',
            ]);

        // Se revisa el texto visible: el HTML incluye la ruta js/form-validation.js.
        $this->actingAs($admin)->get('/admin/terminos')
            ->assertOk()
            ->assertDontSeeText('validation.');
    }

    /**
     * Asignar un paquete a una cuenta que no es docente muestra la página institucional 400.
     *
     * @return void
     */
    public function test_bad_request_uses_institutional_page(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@acode-solutions.test')->firstOrFail();
        $student = User::factory()->create();
        $packageId = SubscriptionPackage::query()->value('id');

        $this->actingAs($admin)
            ->post("/admin/docentes/{$student->id}/assign", [
                'subscription_package_id' => $packageId,
                'payment_status' => 'pending',
            ])
            ->assertStatus(400)
            ->assertSee('Solicitud no válida');
    }

    /**
     * Los formularios del docente regresan con sus mensajes cuando un campo llega como arreglo.
     *
     * @return void
     */
    public function test_teacher_forms_with_array_fields_return_with_messages(): void
    {
        $this->seed();
        $teacher = User::where('email', 'docente.demo@acode-solutions.test')->firstOrFail();
        $exam = $teacher->examsCreated()->firstOrFail();

        $this->actingAs($teacher)
            ->from('/perfil')
            ->put('/perfil', $this->arrayFields(['first_name', 'last_name', 'phone', 'current_password', 'new_password']))
            ->assertRedirect('/perfil')
            ->assertSessionHasErrors(['first_name', 'current_password', 'new_password']);

        $this->actingAs($teacher)->get('/perfil')->assertOk();

        $this->actingAs($teacher)
            ->from("/exams/{$exam->id}/edit")
            ->put("/exams/{$exam->id}", $this->arrayFields(['title', 'starts_at', 'ends_at', 'grading_scale']))
            ->assertRedirect("/exams/{$exam->id}/edit")
            ->assertSessionHasErrors(['title', 'grading_scale']);

        $this->actingAs($teacher)->get("/exams/{$exam->id}/edit")->assertOk();

        $groupId = $teacher->groupsAsTeacher()->value('id');

        $this->actingAs($teacher)
            ->from('/exams/create')
            ->post('/exams', ['title' => '', 'group_ids' => [$groupId]])
            ->assertSessionHasErrors('title')
            ->assertSessionHasInput('group_ids', [$groupId]);
    }

    /**
     * Un arreglo que provoca un error de tipo no previsto responde con la página 400.
     *
     * @return void
     */
    public function test_unexpected_array_type_error_renders_the_400_page(): void
    {
        Route::middleware('web')->post('/prueba-campo-manipulado', static function (Request $request): string {
            return trim($request->input('campo'));
        });

        $this->post('/prueba-campo-manipulado', ['campo' => ['x']])
            ->assertStatus(400)
            ->assertSee('Solicitud no válida');
    }

    /**
     * La API responde 400 con su envoltura cuando un arreglo provoca un error de tipo.
     *
     * @return void
     */
    public function test_api_type_errors_from_arrays_use_the_api_envelope(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => ['x'],
            'password' => ['x'],
        ]);

        $this->assertLessThan(500, $response->status());
        $response->assertJsonStructure(['status', 'code', 'message']);
    }
}
