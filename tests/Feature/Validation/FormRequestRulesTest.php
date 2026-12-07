<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        FormRequestRulesTest.php
 * Ubicación:      tests/Feature/Validation/FormRequestRulesTest.php
 * Requerimiento:  N/A (verificación transversal de validaciones; ADR-017,
 *                 un FormRequest por operación)
 * Autor:          Calvo Sandoval Miguel Alexander (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 03/11/2026
 * Descripción:    Prueba parametrizada (equivalente PHP de pytest
 *                 parametrize) de las reglas de validación de los
 *                 FormRequest de registro, acceso, grupos, exámenes,
 *                 incidentes y dispositivos: valores válidos, límites
 *                 exactos (100 vs 101 caracteres, 9/10/11 dígitos, etc.)
 *                 y valores inválidos. Valida las reglas y mensajes reales
 *                 de cada request con el Validator de Laravel, sin pasar
 *                 por HTTP, de modo que un cambio de regla rompe la prueba.
 * ============================================================================
 */

namespace Tests\Feature\Validation;

use App\Http\Requests\AttemptIncidentStoreRequest;
use App\Http\Requests\DeviceRegisterRequest;
use App\Http\Requests\ExamStoreRequest;
use App\Http\Requests\GroupJoinRequest;
use App\Http\Requests\GroupStoreRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\QuestionBatchStoreRequest;
use App\Http\Requests\QuestionParaphraseStoreRequest;
use App\Http\Requests\QuestionUpdateRequest;
use App\Http\Requests\RegisterStudentRequest;
use App\Http\Requests\RegisterTeacherRequest;
use App\Http\Requests\ResubmitTeacherVerificationRequest;
use App\Http\Requests\SubjectMergeRequest;
use App\Http\Requests\VerifyTwoFactorRequest;
use App\Models\Group;
use App\Models\MultipleChoiceItem;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormRequestRulesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Marca de un campo que debe quitarse del payload (distinta de null).
     */
    private const UNSET = '__UNSET__';

    // ------------------------------------------------------------------
    // Utilidades
    // ------------------------------------------------------------------

    /**
     * Valida un payload con las reglas y mensajes reales del request.
     *
     * @param  array<string, mixed>  $payload
     */
    private function validate(FormRequest $request, array $payload): ValidatorInstance
    {
        return Validator::make($payload, $request->rules(), $request->messages());
    }

    /**
     * Combina el payload base con los cambios del caso; UNSET elimina la clave.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if ($value === self::UNSET) {
                unset($base[$key]);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertRule(FormRequest $request, array $payload, ?string $errorField): void
    {
        $validator = $this->validate($request, $payload);

        if ($errorField === null) {
            $this->assertSame([], $validator->errors()->toArray(), 'Se esperaba un payload válido.');

            return;
        }

        $this->assertTrue(
            $validator->errors()->has($errorField),
            "Se esperaba error en '{$errorField}'; errores: ".json_encode($validator->errors()->toArray()),
        );
    }

    // ------------------------------------------------------------------
    // Registro de alumno
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private static function studentBase(): array
    {
        return [
            'first_name' => 'Ana Sofía',
            'last_name' => 'García Núñez',
            'email' => 'ana.nueva@alumnos.acode-solutions.test',
            'phone' => '5512345678',
            'password' => 'Demo1234',
            'password_confirmation' => 'Demo1234',
            'accepts_privacy_notice' => true,
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function studentCases(): array
    {
        $unset = self::UNSET;

        return [
            'payload completo' => [[], null],
            'sin teléfono (opcional para alumno)' => [['phone' => $unset], null],
            'teléfono nulo' => [['phone' => null], null],
            'nombre con acentos y compuesto' => [['first_name' => 'José Ángel', 'last_name' => 'Peña Ibarra'], null],
            'nombre exactamente 100 caracteres' => [['first_name' => str_repeat('a', 100)], null],
            'apellidos exactamente 100 caracteres' => [['last_name' => str_repeat('a', 100)], null],
            'contraseña de exactamente 8 caracteres' => [
                ['password' => 'Abcd1234', 'password_confirmation' => 'Abcd1234'],
                null,
            ],
            'aviso de privacidad como "on"' => [['accepts_privacy_notice' => 'on'], null],
            'aviso de privacidad como 1' => [['accepts_privacy_notice' => 1], null],
            'nombre ausente' => [['first_name' => $unset], 'first_name'],
            'nombre vacío' => [['first_name' => ''], 'first_name'],
            'nombre con números' => [['first_name' => 'Ana123'], 'first_name'],
            'nombre de 101 caracteres' => [['first_name' => str_repeat('a', 101)], 'first_name'],
            'apellidos ausentes' => [['last_name' => $unset], 'last_name'],
            'apellidos con números' => [['last_name' => 'García123'], 'last_name'],
            'apellidos de 101 caracteres' => [['last_name' => str_repeat('a', 101)], 'last_name'],
            'correo ausente' => [['email' => $unset], 'email'],
            'correo vacío' => [['email' => ''], 'email'],
            'correo sin arroba' => [['email' => 'correo.sin.arroba'], 'email'],
            'correo sin dominio' => [['email' => 'ana@'], 'email'],
            'correo con espacios' => [['email' => 'ana perez@correo.test'], 'email'],
            'correo de más de 255 caracteres' => [['email' => str_repeat('a', 250).'@b.test'], 'email'],
            'teléfono de 9 dígitos' => [['phone' => '551234567'], 'phone'],
            'teléfono de 11 dígitos' => [['phone' => '55123456789'], 'phone'],
            'teléfono con letras' => [['phone' => '55123abc78'], 'phone'],
            'teléfono con espacios' => [['phone' => '55 1234 5678'], 'phone'],
            'teléfono con lada internacional' => [['phone' => '+525512345678'], 'phone'],
            'teléfono con guiones' => [['phone' => '55-1234-5678'], 'phone'],
            'contraseña de 7 caracteres' => [
                ['password' => 'Abcd123', 'password_confirmation' => 'Abcd123'],
                'password',
            ],
            'contraseña ausente' => [['password' => $unset, 'password_confirmation' => $unset], 'password'],
            'contraseña sin confirmación' => [['password_confirmation' => $unset], 'password'],
            'confirmación distinta' => [['password_confirmation' => 'Otra1234'], 'password'],
            'confirmación con distinta capitalización' => [['password_confirmation' => 'demo1234'], 'password'],
            'aviso de privacidad rechazado' => [['accepts_privacy_notice' => false], 'accepts_privacy_notice'],
            'aviso de privacidad ausente' => [['accepts_privacy_notice' => $unset], 'accepts_privacy_notice'],
            'aviso de privacidad "no"' => [['accepts_privacy_notice' => 'no'], 'accepts_privacy_notice'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('studentCases')]
    public function test_register_student_rules(array $overrides, ?string $errorField): void
    {
        $this->assertRule(
            new RegisterStudentRequest(),
            $this->merge(self::studentBase(), $overrides),
            $errorField,
        );
    }

    public function test_register_student_rejects_an_email_that_already_exists(): void
    {
        User::factory()->create(['email' => 'repetido@alumnos.acode-solutions.test']);

        $this->assertRule(
            new RegisterStudentRequest(),
            $this->merge(self::studentBase(), ['email' => 'repetido@alumnos.acode-solutions.test']),
            'email',
        );
    }

    // ------------------------------------------------------------------
    // Registro de docente (teléfono obligatorio + acreditación híbrida ADR-057)
    // ------------------------------------------------------------------

    /**
     * Payload base válido para registro docente por vía abierta (revisión documental).
     *
     * @return array<string, mixed>
     */
    private static function teacherBase(): array
    {
        return array_merge(self::studentBase(), [
            'institution_name' => 'Instituto Politécnico Nacional',
            'educational_level' => 'superior',
            'credential_type' => 'institutional_id',
            'verification_document' => UploadedFile::fake()->create('credencial.pdf', 200, 'application/pdf'),
        ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function teacherCases(): array
    {
        $unset = self::UNSET;

        return [
            'payload completo (vía abierta)' => [[], null],
            'vía rápida con código institucional omite institución, tipo y comprobante' => [[
                'invitation_code' => 'ACS-7K9P-3M4Q',
                'institution_name' => $unset,
                'credential_type' => $unset,
                'verification_document' => $unset,
            ], null],
            'sin teléfono' => [['phone' => $unset], 'phone'],
            'teléfono nulo' => [['phone' => null], 'phone'],
            'teléfono vacío' => [['phone' => ''], 'phone'],
            'teléfono de 9 dígitos' => [['phone' => '551234567'], 'phone'],
            'teléfono de 11 dígitos' => [['phone' => '55123456789'], 'phone'],
            'teléfono con letras' => [['phone' => 'cincocinco'], 'phone'],
            'aviso de privacidad rechazado' => [['accepts_privacy_notice' => false], 'accepts_privacy_notice'],
            'nombre con números' => [['first_name' => 'Ana123'], 'first_name'],
            'nombre de 101 caracteres' => [['first_name' => str_repeat('a', 101)], 'first_name'],
            'apellidos con números' => [['last_name' => 'García123'], 'last_name'],
            'confirmación distinta' => [['password_confirmation' => 'Otra1234'], 'password'],
            'sin institución (vía abierta)' => [['institution_name' => $unset], 'institution_name'],
            'institución vacía (vía abierta)' => [['institution_name' => ''], 'institution_name'],
            'institución de exactamente 150 caracteres' => [['institution_name' => str_repeat('a', 150)], null],
            'institución de 151 caracteres' => [['institution_name' => str_repeat('a', 151)], 'institution_name'],
            'sin tipo de comprobante (vía abierta simplificada)' => [['credential_type' => $unset], null],
            'tipo de comprobante constancia laboral' => [['credential_type' => 'employment_letter'], null],
            'tipo de comprobante horario oficial' => [['credential_type' => 'official_schedule'], null],
            'tipo de comprobante inválido' => [['credential_type' => 'pasaporte'], 'credential_type'],
            'nivel educativo opcional ausente' => [['educational_level' => $unset], null],
            'nivel educativo media superior' => [['educational_level' => 'media_superior'], null],
            'nivel educativo inválido' => [['educational_level' => 'posdoctorado'], 'educational_level'],
            'sin comprobante documental (vía abierta)' => [['verification_document' => $unset], 'verification_document'],
            'comprobante documental no es archivo' => [['verification_document' => 'no-es-archivo'], 'verification_document'],
            'cédula profesional opcional ausente' => [['professional_license' => $unset], null],
            'cédula profesional de 7 dígitos' => [['professional_license' => '1234567'], null],
            'cédula profesional de 8 dígitos' => [['professional_license' => '12345678'], null],
            'cédula profesional de 6 dígitos' => [['professional_license' => '123456'], 'professional_license'],
            'cédula profesional de 9 dígitos' => [['professional_license' => '123456789'], 'professional_license'],
            'cédula profesional con letras' => [['professional_license' => '1234abcd'], 'professional_license'],
            'código de invitación de 33 caracteres' => [['invitation_code' => str_repeat('A', 33)], 'invitation_code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('teacherCases')]
    public function test_register_teacher_rules(array $overrides, ?string $errorField): void
    {
        $this->assertRule(
            new RegisterTeacherRequest(),
            $this->merge(self::teacherBase(), $overrides),
            $errorField,
        );
    }

    public static function teacherEvidenceRequests(): array
    {
        return [
            'registro docente' => [RegisterTeacherRequest::class],
            'reenvío docente' => [ResubmitTeacherVerificationRequest::class],
        ];
    }

    #[DataProvider('teacherEvidenceRequests')]
    public function test_teacher_evidence_validates_the_institution_name(string $requestClass): void
    {
        $request = new $requestClass();
        $payload = self::teacherBase();
        $formatError = 'El campo institución educativa no tiene un formato válido';

        foreach ([
            ['Instituto José María Morelos (Plantel 2) - A.C.', ''],
            ['Docente independiente', ''],
            [str_repeat('Á', 150), ''],
            [str_repeat('Á', 151), 'El campo institución educativa no debe exceder los 150 caracteres'],
            ['12345', $formatError],
            ['!!!', $formatError],
            ['<b>Universidad</b>', $formatError],
            ["Instituto\nModelo", $formatError],
        ] as [$name, $expectedError]) {
            $payload['institution_name'] = $name;
            $validator = $this->validate($request, $payload);
            $this->assertSame($expectedError, $validator->errors()->first('institution_name'), $name);
        }
    }

    #[DataProvider('teacherEvidenceRequests')]
    public function test_teacher_evidence_validates_document_format_and_5mb_limit(string $requestClass): void
    {
        $request = new $requestClass();
        $payload = self::teacherBase();
        $formatError = 'El comprobante de acreditación docente no tiene un formato válido';
        $sizeError = 'El tamaño del comprobante de acreditación docente debe ser menor o igual que 5 MB';
        $files = UploadedFile::fake();
        $png = $files->image('credencial.png');
        $renamed = new UploadedFile($png->getPathname(), 'renombrado.jpg', 'image/jpeg', null, true);
        $text = $files->createWithContent('notas.txt', "Estas son notas de texto ordinario.\n");
        $falsePdf = new UploadedFile($text->getPathname(), 'credencial.pdf', 'application/pdf', null, true);

        foreach ([
            [$files->create('limite.pdf', 5120, 'application/pdf'), ''],
            [$files->image('credencial.jpg'), ''],
            [$files->image('credencial.JPEG'), ''],
            [$png, ''],
            [$renamed, $formatError],
            [$files->create('comprobante.txt', 10, 'application/pdf'), $formatError],
            [$falsePdf, $formatError],
            [$files->create('script.php', 10, 'application/x-php'), $formatError],
            [$files->create('nota.txt', 10, 'text/plain'), $formatError],
            [$files->create('binario.exe', 10, 'application/octet-stream'), $formatError],
            [$files->create('excedido.pdf', 5121, 'application/pdf'), $sizeError],
        ] as [$file, $expectedError]) {
            $payload['verification_document'] = $file;
            $validator = $this->validate($request, $payload);
            $this->assertSame($expectedError, $validator->errors()->first('verification_document'), $file->getClientOriginalName());
        }
    }

    public function test_resubmission_requires_document_and_institution_even_when_an_invitation_code_is_sent(): void
    {
        $validator = $this->validate(new ResubmitTeacherVerificationRequest(), ['invitation_code' => 'ACS-7K9P-3M4Q']);

        $this->assertSame('El campo institución educativa es obligatorio', $validator->errors()->first('institution_name'));
        $this->assertSame('El campo comprobante de acreditación docente es obligatorio', $validator->errors()->first('verification_document'));
    }

    // ------------------------------------------------------------------
    // Inicio de sesión
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function loginCases(): array
    {
        $unset = self::UNSET;

        return [
            'credenciales completas' => [[], null],
            'correo ausente' => [['email' => $unset], 'email'],
            'correo mal formado' => [['email' => 'sin-arroba'], 'email'],
            'contraseña ausente' => [['password' => $unset], 'password'],
            'contraseña vacía' => [['password' => ''], 'password'],
            'contraseña numérica (debe ser texto)' => [['password' => 12345678], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('loginCases')]
    public function test_login_rules(array $overrides, ?string $errorField): void
    {
        $this->assertRule(
            new LoginRequest(),
            $this->merge(['email' => 'ana@alumnos.acode-solutions.test', 'password' => 'Demo1234'], $overrides),
            $errorField,
        );
    }

    // ------------------------------------------------------------------
    // Segundo factor (código de 6 dígitos)
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: mixed, 1: ?string}>
     */
    public static function twoFactorCodes(): array
    {
        return [
            'seis dígitos' => ['123456', null],
            'ceros a la izquierda' => ['000000', null],
            'numérico entero de seis dígitos' => [123456, null],
            'cinco dígitos' => ['12345', 'code'],
            'siete dígitos' => ['1234567', 'code'],
            'letras' => ['abcdef', 'code'],
            'mezcla de letras y números' => ['12a456', 'code'],
            'con espacio en medio' => ['123 56', 'code'],
            'con espacio al inicio' => [' 12345', 'code'],
            'vacío' => ['', 'code'],
            'nulo' => [null, 'code'],
            'con signo' => ['+12345', 'code'],
            'decimal' => ['12.456', 'code'],
        ];
    }

    #[DataProvider('twoFactorCodes')]
    public function test_two_factor_code_rules(mixed $code, ?string $errorField): void
    {
        $this->assertRule(new VerifyTwoFactorRequest(), ['code' => $code], $errorField);
    }

    public function test_two_factor_requires_the_code_field(): void
    {
        $this->assertRule(new VerifyTwoFactorRequest(), [], 'code');
    }

    public function test_two_factor_user_id_must_exist_when_sent(): void
    {
        $this->assertRule(new VerifyTwoFactorRequest(), ['code' => '123456', 'user_id' => 999999], 'user_id');
        $this->assertRule(new VerifyTwoFactorRequest(), ['code' => '123456', 'user_id' => 'abc'], 'user_id');

        $user = User::factory()->create();
        $this->assertRule(new VerifyTwoFactorRequest(), ['code' => '123456', 'user_id' => $user->id], null);
    }

    // ------------------------------------------------------------------
    // Unirse a un grupo (folio / QR)
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function groupJoinCases(): array
    {
        return [
            'folio válido' => [['folio' => 'ABCD1234'], null],
            'folio de exactamente 12 caracteres' => [['folio' => str_repeat('A', 12)], null],
            'solo access_folio' => [['access_folio' => 'ABCD1234'], null],
            'solo qr_payload' => [['qr_payload' => 'ABCD1234'], null],
            'sin ningún identificador' => [[], 'folio'],
            'folio vacío y sin QR' => [['folio' => ''], 'folio'],
            'folio de 13 caracteres' => [['folio' => str_repeat('A', 13)], 'folio'],
            'access_folio de 13 caracteres' => [['access_folio' => str_repeat('A', 13)], 'access_folio'],
            'qr_payload de 256 caracteres' => [['qr_payload' => str_repeat('A', 256)], 'qr_payload'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('groupJoinCases')]
    public function test_group_join_rules(array $payload, ?string $errorField): void
    {
        $this->assertRule(new GroupJoinRequest(), $payload, $errorField);
    }

    // ------------------------------------------------------------------
    // Crear grupo
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function groupStoreCases(): array
    {
        $unset = self::UNSET;

        return [
            'nombre y materia' => [[], null],
            'sin materia (opcional)' => [['subject' => $unset], null],
            'materia nula' => [['subject' => null], null],
            'nombre de exactamente 120 caracteres' => [['name' => str_repeat('a', 120)], null],
            'materia de exactamente 120 caracteres' => [['subject' => str_repeat('a', 120)], null],
            'nombre ausente' => [['name' => $unset], 'name'],
            'nombre vacío' => [['name' => ''], 'name'],
            'nombre de 121 caracteres' => [['name' => str_repeat('a', 121)], 'name'],
            'materia de 121 caracteres' => [['subject' => str_repeat('a', 121)], 'subject'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('groupStoreCases')]
    public function test_group_store_rules(array $overrides, ?string $errorField): void
    {
        $this->assertRule(
            new GroupStoreRequest(),
            $this->merge(['name' => 'Auditoría de Sistemas - 7A', 'subject' => 'Auditoría'], $overrides),
            $errorField,
        );
    }

    // ------------------------------------------------------------------
    // Crear examen
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private static function examBase(): array
    {
        return [
            'title' => 'Parcial 1 - Auditoría de Sistemas',
            'description' => 'Unidades 1 y 2',
            'grading_scale' => '0-10',
            'result_visibility_mode' => 'final_score',
            'max_allowed_incidents' => 3,
            'starts_at' => '2026-11-10 08:00:00',
            'ends_at' => '2026-11-10 10:00:00',
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function examCases(): array
    {
        $unset = self::UNSET;

        return [
            'examen completo' => [[], null],
            'escala 0-100' => [['grading_scale' => '0-100'], null],
            'visibilidad estimated_score' => [['result_visibility_mode' => 'estimated_score'], null],
            'visibilidad objective_only_pending' => [['result_visibility_mode' => 'objective_only_pending'], null],
            'visibilidad hidden' => [['result_visibility_mode' => 'hidden'], null],
            'cero incidentes permitidos' => [['max_allowed_incidents' => 0], null],
            'descripción nula' => [['description' => null], null],
            'título de exactamente 150 caracteres' => [['title' => str_repeat('a', 150)], null],
            'título ausente' => [['title' => $unset], 'title'],
            'título de 151 caracteres' => [['title' => str_repeat('a', 151)], 'title'],
            'escala inválida 0-5' => [['grading_scale' => '0-5'], 'grading_scale'],
            'escala ausente' => [['grading_scale' => $unset], 'grading_scale'],
            'visibilidad inválida' => [['result_visibility_mode' => 'publico'], 'result_visibility_mode'],
            'visibilidad ausente' => [['result_visibility_mode' => $unset], 'result_visibility_mode'],
            'incidentes negativos' => [['max_allowed_incidents' => -1], 'max_allowed_incidents'],
            'incidentes no numéricos' => [['max_allowed_incidents' => 'tres'], 'max_allowed_incidents'],
            'incidentes decimales' => [['max_allowed_incidents' => 2.5], 'max_allowed_incidents'],
            'incidentes ausentes' => [['max_allowed_incidents' => $unset], 'max_allowed_incidents'],
            'inicio ausente' => [['starts_at' => $unset], 'starts_at'],
            'inicio que no es fecha' => [['starts_at' => 'mañana temprano'], 'starts_at'],
            'inicio en un minuto pasado' => [['starts_at' => '2026-11-10 07:59:59'], 'starts_at'],
            'inicio futuro' => [['starts_at' => '2026-11-10 09:00:00'], null],
            'cierre ausente' => [['ends_at' => $unset], 'ends_at'],
            'cierre antes del inicio' => [['ends_at' => '2026-11-10 07:59:00'], 'ends_at'],
            'cierre igual al inicio' => [['ends_at' => '2026-11-10 08:00:00'], 'ends_at'],
            'cierre posterior al inicio pero pasado' => [['ends_at' => '2026-11-10 08:00:20'], 'ends_at'],
            'cierre que no es fecha' => [['ends_at' => '31/31/2026'], 'ends_at'],
            'group_ids que no es arreglo' => [['group_ids' => 'uno'], 'group_ids'],
            'group_ids con valores no enteros' => [['group_ids' => ['abc']], 'group_ids.0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('examCases')]
    public function test_exam_store_rules(array $overrides, ?string $errorField): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(8, 0, 40));
        $teacher = User::factory()->teacher()->create();
        $request = ExamStoreRequest::create('/exams', 'POST');
        $request->setUserResolver(fn () => $teacher);

        $this->assertRule($request, $this->merge(self::examBase(), $overrides), $errorField);
    }

    public function test_exam_store_only_accepts_groups_owned_by_the_teacher(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(8, 0, 40));
        $teacher = User::factory()->teacher()->create();
        $other = User::factory()->teacher()->create();

        $ownGroup = Group::create(['teacher_id' => $teacher->id, 'name' => 'Propio', 'access_folio' => 'PROPIO01']);
        $foreignGroup = Group::create(['teacher_id' => $other->id, 'name' => 'Ajeno', 'access_folio' => 'AJENO001']);

        $request = ExamStoreRequest::create('/exams', 'POST');
        $request->setUserResolver(fn () => $teacher);

        $this->assertRule($request, $this->merge(self::examBase(), ['group_ids' => [$ownGroup->id]]), null);
        $this->assertRule(
            $request,
            $this->merge(self::examBase(), ['group_ids' => [$foreignGroup->id]]),
            'group_ids.0',
        );
        $this->assertRule(
            $request,
            $this->merge(self::examBase(), ['group_ids' => [$ownGroup->id, $foreignGroup->id]]),
            'group_ids.1',
        );
        $this->assertRule($request, $this->merge(self::examBase(), ['group_ids' => [999999]]), 'group_ids.0');
    }

    // ------------------------------------------------------------------
    // Incidentes de integridad del intento
    // ------------------------------------------------------------------

    /**
     * Los tres primeros valores son los que envía hoy la app móvil
     * (ExamIncidentEnum.apiValue, MPM-V3 §7.7): si el backend dejara de
     * aceptarlos, la app móvil rompería.
     *
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function incidentCases(): array
    {
        return [
            'móvil: app_left' => [['incident_type' => 'app_left'], null],
            'móvil: multi_window' => [['incident_type' => 'multi_window'], null],
            'móvil: focus_lost' => [['incident_type' => 'focus_lost'], null],
            'web: tab_switch' => [['incident_type' => 'tab_switch'], null],
            'screenshot_attempt' => [['incident_type' => 'screenshot_attempt'], null],
            'con descripción de 500 caracteres' => [
                ['incident_type' => 'focus_lost', 'description' => str_repeat('a', 500)],
                null,
            ],
            'tipo desconocido' => [['incident_type' => 'hackeo'], 'incident_type'],
            'tipo con otra capitalización' => [['incident_type' => 'APP_LEFT'], 'incident_type'],
            'tipo vacío' => [['incident_type' => ''], 'incident_type'],
            'sin tipo' => [[], 'incident_type'],
            'descripción de 501 caracteres' => [
                ['incident_type' => 'focus_lost', 'description' => str_repeat('a', 501)],
                'description',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('incidentCases')]
    public function test_attempt_incident_rules(array $payload, ?string $errorField): void
    {
        $this->assertRule(new AttemptIncidentStoreRequest(), $payload, $errorField);
    }

    // ------------------------------------------------------------------
    // Registro de dispositivo (token push)
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function deviceCases(): array
    {
        $unset = self::UNSET;

        return [
            'token y plataforma android' => [[], null],
            'plataforma ios' => [['platform' => 'ios'], null],
            'plataforma web' => [['platform' => 'web'], null],
            'token de exactamente 512 caracteres' => [['token' => str_repeat('t', 512)], null],
            'modelo y versión opcionales' => [['model' => 'Pixel 7', 'os_version' => '14'], null],
            'token ausente' => [['token' => $unset], 'token'],
            'token de 513 caracteres' => [['token' => str_repeat('t', 513)], 'token'],
            'plataforma desconocida' => [['platform' => 'windows'], 'platform'],
            'plataforma ausente' => [['platform' => $unset], 'platform'],
            'modelo de 121 caracteres' => [['model' => str_repeat('m', 121)], 'model'],
            'versión de SO de 61 caracteres' => [['os_version' => str_repeat('v', 61)], 'os_version'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('deviceCases')]
    public function test_device_register_rules(array $overrides, ?string $errorField): void
    {
        $this->assertRule(
            new DeviceRegisterRequest(),
            $this->merge(['token' => 'fcm-token-de-prueba', 'platform' => 'android'], $overrides),
            $errorField,
        );
    }

    // ------------------------------------------------------------------
    // Mensajes: cada error visible debe estar en español (MPW-V3)
    // ------------------------------------------------------------------

    public function test_error_messages_are_in_spanish_for_registration(): void
    {
        $validator = $this->validate(
            new RegisterStudentRequest(),
            $this->merge(
                self::studentBase(),
                ['first_name' => '', 'phone' => '123', 'accepts_privacy_notice' => false],
            ),
        );

        $this->assertSame('El campo nombre es obligatorio', $validator->errors()->first('first_name'));
        $this->assertSame('El teléfono debe contener 10 dígitos', $validator->errors()->first('phone'));
        $this->assertSame(
            'Debes aceptar el aviso de privacidad para continuar',
            $validator->errors()->first('accepts_privacy_notice'),
        );
    }

    public function test_registration_rejects_invalid_email_domains_with_the_spanish_message(): void
    {
        foreach ([
            [new RegisterStudentRequest(), self::studentBase()],
            [new RegisterTeacherRequest(), self::teacherBase()],
        ] as [$request, $payload]) {
            $payload['email'] = 'registro@ejemplo.invalid';

            $this->assertSame([
                'email' => ['El correo electrónico no tiene un formato válido'],
            ], $this->validate($request, $payload)->errors()->toArray());
        }
    }

    // ------------------------------------------------------------------
    // Banco de Preguntas: MPW-V3 Tabla 18, Unicode, paridad e inmutabilidad
    // ------------------------------------------------------------------

    public function test_question_store_validation_messages_are_spanish_and_never_raw_translation_keys(): void
    {
        $teacher = User::factory()->teacher()->create();

        // 1. multiple_choice sin options ni correct_option_index
        $mcResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'MC Incompleto',
            'stem' => 'Enunciado MC válido',
            'question_type' => 'multiple_choice',
            'default_points' => 2,
            'default_time_seconds' => 60,
        ]);
        $mcResponse->assertStatus(422);
        $mcResponse->assertJsonValidationErrors(['options', 'correct_option_index']);
        $this->assertSame('El campo opciones de respuesta es obligatorio', $mcResponse->json('errors.options.0'));
        $this->assertSame('El campo respuesta correcta es obligatorio', $mcResponse->json('errors.correct_option_index.0'));

        // 2. matching sin concepts ni definitions
        $matchingResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Matching Incompleto',
            'stem' => 'Enunciado matching válido',
            'question_type' => 'matching',
            'default_points' => 3,
            'default_time_seconds' => 90,
        ]);
        $matchingResponse->assertStatus(422);
        $matchingResponse->assertJsonValidationErrors(['concepts', 'definitions']);
        $this->assertSame('El campo conceptos es obligatorio', $matchingResponse->json('errors.concepts.0'));
        $this->assertSame('El campo definiciones es obligatorio', $matchingResponse->json('errors.definitions.0'));

        // 3. open sin reference_answer
        $openResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Open Incompleto',
            'stem' => 'Enunciado abierto válido',
            'question_type' => 'open',
            'default_points' => 4,
            'default_time_seconds' => 120,
        ]);
        $openResponse->assertStatus(422);
        $openResponse->assertJsonValidationErrors(['reference_answer']);
        $this->assertSame('El campo respuesta de referencia es obligatorio', $openResponse->json('errors.reference_answer.0'));

        // 4. code sin programming_language, reference_solution y sin starter_code con is_find_error=1
        $codeResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Code Incompleto',
            'stem' => 'Enunciado de código válido',
            'question_type' => 'code',
            'default_points' => 5,
            'default_time_seconds' => 180,
            'is_find_error' => '1',
        ]);
        $codeResponse->assertStatus(422);
        $codeResponse->assertJsonValidationErrors(['programming_language', 'reference_solution', 'starter_code']);
        $this->assertSame('El campo lenguaje de programación es obligatorio', $codeResponse->json('errors.programming_language.0'));
        $this->assertSame('El campo solución de referencia es obligatorio', $codeResponse->json('errors.reference_solution.0'));
        $this->assertSame(
            'En la modalidad de encontrar el error, el código inicial con defecto es obligatorio',
            $codeResponse->json('errors.starter_code.0'),
        );

        // Ningún mensaje de error debe exponer claves sin traducir (.required_if / validation.*)
        foreach ([$mcResponse, $matchingResponse, $openResponse, $codeResponse] as $resp) {
            foreach ($resp->json('errors') as $fieldErrors) {
                foreach ($fieldErrors as $msg) {
                    $this->assertStringNotContainsString('validation.', $msg);
                    $this->assertStringNotContainsString('required_if', $msg);
                }
            }
        }
    }

    public function test_question_store_rejects_parity_mismatch_duplicates_and_invisible_unicode_spaces(): void
    {
        $teacher = User::factory()->teacher()->create();

        // 1. Paridad count(concepts) !== count(definitions)
        $parityResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Matching Desbalanceado',
            'stem' => 'Relacione los pares correctamente',
            'question_type' => 'matching',
            'default_points' => 3,
            'default_time_seconds' => 90,
            'concepts' => ['Concepto 1', 'Concepto 2', 'Concepto 3'],
            'definitions' => ['Definición 1', 'Definición 2'],
        ]);
        $parityResponse->assertStatus(422);
        $parityResponse->assertJsonValidationErrors(['definitions']);
        $this->assertSame(
            'La cantidad de conceptos y definiciones debe ser exactamente igual.',
            $parityResponse->json('errors.definitions.0'),
        );

        // 2. Duplicados en options
        $dupOptionsResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Opciones Duplicadas',
            'stem' => 'Seleccione una alternativa',
            'question_type' => 'multiple_choice',
            'default_points' => 2,
            'default_time_seconds' => 60,
            'options' => ['TCP', 'TCP'],
            'correct_option_index' => 0,
        ]);
        $dupOptionsResponse->assertStatus(422);
        $dupOptionsResponse->assertJsonValidationErrors(['options.1']);
        $this->assertSame('Las alternativas de respuesta no pueden repetirse', $dupOptionsResponse->json('errors')['options.1'][0]);

        // 3. Duplicados en concepts y definitions
        $dupMatchingResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Matching Duplicado',
            'stem' => 'Relacione sin duplicados',
            'question_type' => 'matching',
            'default_points' => 3,
            'default_time_seconds' => 90,
            'concepts' => ['Clase', 'Clase'],
            'definitions' => ['Molde', 'Molde'],
        ]);
        $dupMatchingResponse->assertStatus(422);
        $dupMatchingResponse->assertJsonValidationErrors(['concepts.1', 'definitions.1']);
        $this->assertSame('Los conceptos de la columna izquierda no pueden repetirse', $dupMatchingResponse->json('errors')['concepts.1'][0]);
        $this->assertSame('Las definiciones de la columna derecha no pueden repetirse', $dupMatchingResponse->json('errors')['definitions.1'][0]);

        // 4. Espacios Unicode invisibles (\u{00A0}, \u{200B}, \u{FEFF}) rechazados cuando dejan campos vacíos
        $unicodeBlankResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => "\u{00A0}\u{200B}\u{FEFF}   ",
            'stem' => "\u{200B}\u{00A0}",
            'question_type' => 'code',
            'default_points' => 5,
            'default_time_seconds' => 120,
            'programming_language' => "\u{00A0}\u{200B}",
            'is_find_error' => '1',
            'starter_code' => "\u{00A0}\u{200B}",
            'reference_solution' => "\u{200B} ",
        ]);
        $unicodeBlankResponse->assertStatus(422);
        $unicodeBlankResponse->assertJsonValidationErrors([
            'title',
            'stem',
            'programming_language',
            'starter_code',
            'reference_solution',
        ]);
    }

    public function test_question_store_rejects_initial_paraphrase_equivalent_to_stem_or_duplicated(): void
    {
        $teacher = User::factory()->teacher()->create();

        // 1. Paráfrasis inicial igual al stem (incluso variando mayúsculas, espacios y Unicode invisible)
        $sameAsStemResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Reactivo con Paráfrasis Equivalente',
            'stem' => '¿Cuál es la complejidad temporal de búsqueda binaria?',
            'question_type' => 'open',
            'default_points' => 4,
            'default_time_seconds' => 120,
            'reference_answer' => 'O(log n)',
            'initial_paraphrases' => ["  ¿CUÁL\u{00A0}ES la  complejidad\u{200B} temporal de búsqueda binaria? "],
        ]);
        $sameAsStemResponse->assertStatus(422);
        $sameAsStemResponse->assertJsonValidationErrors(['initial_paraphrases.0']);

        // 2. Más de 3 paráfrasis iniciales o duplicadas entre sí
        $tooManyResponse = $this->actingAs($teacher)->postJson(route('questions.store'), [
            'title' => 'Exceso de Paráfrasis Iniciales',
            'stem' => 'Enunciado principal único',
            'question_type' => 'open',
            'default_points' => 4,
            'default_time_seconds' => 120,
            'reference_answer' => 'Respuesta modelo',
            'initial_paraphrases' => ['Variante 1', 'Variante 2', 'Variante 3', 'Variante 4'],
        ]);
        $tooManyResponse->assertStatus(422);
        $tooManyResponse->assertJsonValidationErrors(['initial_paraphrases']);
    }

    public function test_question_update_enforces_question_type_immutability_and_tabla_17_validation(): void
    {
        $teacher = User::factory()->teacher()->create();
        $variant = MultipleChoiceItem::create([
            'options_payload' => [
                ['index' => 0, 'text' => 'Alternativa A'],
                ['index' => 1, 'text' => 'Alternativa B'],
            ],
            'correct_option_index' => 0,
        ]);
        $question = Question::create([
            'teacher_id' => $teacher->id,
            'title' => 'Pregunta Inmutable',
            'stem' => 'Enunciado original de opción múltiple',
            'question_type' => 'multiple_choice',
            'default_points' => 2,
            'default_time_seconds' => 60,
            'questionable_type' => MultipleChoiceItem::class,
            'questionable_id' => $variant->id,
        ]);

        // 1. [MEDIA-01] Intentar mutar question_type a 'open' con payload open falla porque prepareForValidation restaura 'multiple_choice'
        $mutatingWithOpenPayload = $this->actingAs($teacher)->putJson(route('questions.update', $question), [
            'title' => 'Intento Mutación Tipo',
            'stem' => 'Enunciado mutado a open',
            'question_type' => 'open',
            'default_points' => 3,
            'default_time_seconds' => 90,
            'reference_answer' => 'Respuesta modelo abierta',
        ]);
        $mutatingWithOpenPayload->assertStatus(422);
        $mutatingWithOpenPayload->assertJsonValidationErrors(['options', 'correct_option_index']);
        $this->assertSame('multiple_choice', $question->fresh()->question_type);

        // 2. Incluso enviando options válidos + question_type='open', jamás muta question_type en BD
        $mutatingWithMcPayload = $this->actingAs($teacher)->put(route('questions.update', $question), [
            'title' => 'Intento Mutación Forzada',
            'stem' => 'Enunciado actualizado manteniendo tipo',
            'question_type' => 'open',
            'default_points' => 3,
            'default_time_seconds' => 90,
            'options' => ['Alternativa X', 'Alternativa Y'],
            'correct_option_index' => 1,
        ]);
        $mutatingWithMcPayload->assertRedirect(route('questions.show', $question));
        $this->assertSame('multiple_choice', $question->fresh()->question_type);

        // 3. Validación directa de reglas con ruta enlazada rechaza question_type !== actual
        $updateRequest = QuestionUpdateRequest::create("/questions/{$question->id}", 'PUT');
        $route = new Route('PUT', 'questions/{question}', []);
        $route->bind($updateRequest);
        $route->setParameter('question', $question->fresh());
        $updateRequest->setRouteResolver(fn () => $route);
        $updateRequest->setUserResolver(fn () => $teacher);

        $validator = $this->validate($updateRequest, [
            'title' => 'Prueba directa',
            'stem' => 'Enunciado directo',
            'question_type' => 'open',
            'default_points' => 2,
            'default_time_seconds' => 60,
            'reference_answer' => 'Respuesta',
        ]);
        $this->assertTrue($validator->errors()->has('question_type'));
        $this->assertSame('La opción seleccionada en tipo de reactivo no es válida', $validator->errors()->first('question_type'));
    }

    public function test_question_paraphrase_batch_and_subject_merge_form_requests(): void
    {
        $teacher = User::factory()->teacher()->create();

        // BatchStore: rechaza >30 reactivos y mensajes Tabla 17
        $batchRequest = QuestionBatchStoreRequest::create('/questions/batch', 'POST');
        $batchRequest->setUserResolver(fn () => $teacher);
        $this->assertRule($batchRequest, ['items' => []], 'items');

        $tooManyItems = array_fill(0, 31, [
            'title' => 'Item',
            'stem' => 'Enunciado válido',
            'question_type' => 'open',
            'default_points' => 2,
            'default_time_seconds' => 60,
            'reference_answer' => 'Respuesta',
        ]);
        $this->assertRule($batchRequest, ['items' => $tooManyItems], 'items');

        // ParaphraseStore: max 500 chars
        $paraphraseRequest = new QuestionParaphraseStoreRequest();
        $this->assertRule($paraphraseRequest, ['stem' => str_repeat('a', 501)], 'stem');
        $this->assertRule($paraphraseRequest, ['stem' => 'ab'], 'stem');

        // SubjectMerge: valida source_subject_ids y target_name
        $mergeRequest = SubjectMergeRequest::create('/questions/subjects/merge', 'POST');
        $mergeRequest->setUserResolver(fn () => $teacher);
        $this->assertRule($mergeRequest, ['source_subject_ids' => [], 'target_name' => 'A'], 'source_subject_ids');
        $this->assertRule($mergeRequest, ['source_subject_ids' => [], 'target_name' => 'A'], 'target_name');
    }
}
