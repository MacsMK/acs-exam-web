<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        StudentProfilePhotoTest.php
 * Ubicación:      tests/Feature/Auth/StudentProfilePhotoTest.php
 * Requerimiento:  RF-AUT-008, RF-AUT-009 (ACT-WEB-038)
 * Autor:          Meneses Mendoza Elizabeth
 * Versión:        1.0.0
 * Fecha Creación: 19/11/2026
 * Descripción:    Fotografía opcional del estudiante (JPG o PNG hasta 5 MB)
 *                 en el registro web y por API, guardada en disco privado y
 *                 visible solo para quien tiene permiso; sin fotografía se
 *                 muestra la imagen predeterminada.
 * ============================================================================
 */

namespace Tests\Feature\Auth;

use App\Models\Group;
use App\Models\PrivacyNotice;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class StudentProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ProfilePhotoService::DISK);
    }

    public function test_web_registration_stores_the_optional_photo_privately(): void
    {
        $this->post(route('auth.register.student.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('yo.png', 300, 300)->size(800),
        ]))->assertSessionHasNoErrors();

        $user = User::where('email', 'alumna@example.test')->firstOrFail();
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk(ProfilePhotoService::DISK)->assertExists($user->profile_photo_path);
    }

    public function test_photo_must_be_jpg_or_png_up_to_5_mb(): void
    {
        $this->post(route('auth.register.student.store'), $this->payload([
            'photo' => UploadedFile::fake()->create('foto.gif', 100, 'image/gif'),
        ]))->assertSessionHasErrors(['photo' => 'La fotografía debe ser una imagen JPG o PNG']);

        $this->post(route('auth.register.student.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('grande.jpg')->size(6000),
        ]))->assertSessionHasErrors(['photo' => 'La fotografía no debe exceder los 5 MB']);

        $this->assertFalse(User::where('email', 'alumna@example.test')->exists());
    }

    public function test_api_registration_accepts_the_photo(): void
    {
        $this->post('/api/v1/auth/register/student', $this->payload([
            'photo' => UploadedFile::fake()->image('yo.jpg')->size(500),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $this->assertNotNull(User::where('email', 'alumna@example.test')->value('profile_photo_path'));
    }

    public function test_api_shows_the_official_message_when_the_photo_does_not_reach_the_server(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, 'parcial');
        $photo = new UploadedFile($path, 'foto.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

        $this->post('/api/v1/auth/register/student', $this->payload(['photo' => $photo]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.photo.0', 'La fotografía no debe exceder los 5 MB');

        $this->assertFalse(User::where('email', 'alumna@example.test')->exists());
    }

    public function test_without_photo_the_default_image_is_shown(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->get(route('account.profile'))
            ->assertOk()
            ->assertSee('Imagen predeterminada de', false);
    }

    public function test_photo_is_visible_to_owner_and_group_teacher_but_not_to_others(): void
    {
        $student = $this->student();
        app(ProfilePhotoService::class)->store($student, UploadedFile::fake()->image('yo.jpg'));

        $teacher = $this->user('teacher', 'docente@example.test');
        $group = Group::create(['teacher_id' => $teacher->id, 'name' => 'A', 'access_folio' => 'FOTO1234', 'is_closed' => false]);
        $group->students()->attach($student->id, ['joined_at' => now()]);
        $stranger = $this->user('student', 'otro@example.test');

        $this->actingAs($student)->get(route('users.photo', $student))->assertOk();
        $this->actingAs($teacher)->get(route('users.photo', $student))->assertOk();
        $this->actingAs($stranger)->get(route('users.photo', $student))->assertForbidden();
    }

    public function test_student_replaces_photo_from_profile_and_old_file_is_removed(): void
    {
        $student = $this->student();
        $photos = app(ProfilePhotoService::class);
        $photos->store($student, UploadedFile::fake()->image('vieja.jpg'));
        $oldPath = $student->fresh()->profile_photo_path;

        $this->actingAs($student)
            ->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('nueva.png')->size(300)])
            ->assertRedirect(route('account.profile'))
            ->assertSessionHas('status');

        $newPath = $student->fresh()->profile_photo_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk(ProfilePhotoService::DISK)->assertExists($newPath);
        Storage::disk(ProfilePhotoService::DISK)->assertMissing($oldPath);
    }

    public function test_photo_update_validates_format_and_is_only_for_students(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->create('foto.gif', 50, 'image/gif')])
            ->assertSessionHasErrors(['photo' => 'La fotografía debe ser una imagen JPG o PNG']);

        $admin = $this->user('super_admin', 'admin@example.test');
        $this->actingAs($admin)
            ->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertForbidden();
    }

    public function test_truncated_png_is_rejected_on_both_registration_forms_and_when_replacing_a_photo(): void
    {
        $original = UploadedFile::fake()->image('original.png');
        $bytes = substr($original->get(), 0, 35);
        $truncated = fn () => UploadedFile::fake()->createWithContent('foto.png', $bytes);

        $this->postJson('/api/v1/auth/register/student', $this->payload(['photo' => $truncated()]))
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post(route('auth.register.student.store'), $this->payload(['photo' => $truncated()]))
            ->assertSessionHasErrors('photo');
        $this->assertDatabaseMissing('acs_users', ['email' => 'alumna@example.test']);

        $student = $this->student();
        app(ProfilePhotoService::class)->store($student, $original);
        $saved = $student->fresh()->profile_photo_path;
        $this->actingAs($student)->post(route('account.profile.photo'), ['photo' => $truncated()])
            ->assertSessionHasErrors('photo');
        $this->assertSame($saved, $student->fresh()->profile_photo_path);
        $this->assertSame($original->get(), Storage::disk('local')->get($saved));
    }

    public function test_a_jpeg_with_its_end_marker_cut_off_cannot_register_a_photo(): void
    {
        $jpeg = UploadedFile::fake()->image('foto.jpg')->get();
        $this->assertStringEndsWith("\xff\xd9", $jpeg);
        $truncated = UploadedFile::fake()->createWithContent('foto.jpg', substr($jpeg, 0, -2));
        $this->postJson('/api/v1/auth/register/student', $this->payload(['photo' => $truncated]))
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertDatabaseMissing('acs_users', ['email' => 'alumna@example.test']);
    }

    public function test_registration_rolls_back_and_sends_no_mail_when_photo_storage_is_unavailable(): void
    {
        Event::fake([MessageSent::class]);
        $disk = Storage::disk('local');
        $disk->put('profile-photos', 'Este fichero impide crear el directorio privado.');
        $payload = $this->payload(['photo' => UploadedFile::fake()->image('foto.jpg')]);

        $this->post('/api/v1/auth/register/student', $payload, ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post(route('auth.register.student.store'), $payload)->assertSessionHasErrors('photo');
        $this->assertDatabaseMissing('acs_users', ['email' => $payload['email']]);
        $this->assertDatabaseCount('acs_privacy_acceptances', 0);
        Event::assertNotDispatched(MessageSent::class);

        $disk->delete('profile-photos');
        $this->post('/api/v1/auth/register/student', $payload, ['Accept' => 'application/json'])->assertCreated();
        $user = User::whereEmail($payload['email'])->sole();
        $this->assertCount(1, $user->privacyAcceptances);
        $this->assertSame('test', $user->two_factor_delivery);
        $disk->assertExists($user->profile_photo_path);
    }

    public function test_new_photo_is_removed_if_two_factor_fails_after_the_file_was_saved(): void
    {
        config(['mail.default' => 'log', 'auth.two_factor_demo' => false]);
        $this->post('/api/v1/auth/register/student', $this->payload([
            'photo' => UploadedFile::fake()->image('foto.jpg'),
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('acs_users', ['email' => 'alumna@example.test']);
        $this->assertDatabaseCount('acs_privacy_acceptances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failed_replacement_keeps_the_old_photo_and_allows_a_retry(): void
    {
        $student = $this->student();
        $photos = app(ProfilePhotoService::class);
        $oldPhoto = UploadedFile::fake()->image('old.jpg');
        $photos->store($student, $oldPhoto);
        $previous = $student->fresh()->profile_photo_path;
        $working = Storage::disk('local');

        $unavailable = Mockery::mock(FilesystemAdapter::class);
        $unavailable->shouldReceive('putFileAs')->once()->andReturn(false);
        $unavailable->shouldReceive('delete')->once()->with(Mockery::on(fn ($path) => $path !== $previous))->andReturn(true);
        Storage::set('local', $unavailable);
        $this->actingAs($student)->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('new.png')])
            ->assertSessionHasErrors('photo')->assertSessionMissing('status');
        Storage::set('local', $working);

        $this->assertSame($previous, $student->fresh()->profile_photo_path);
        $this->assertSame($oldPhoto->get(), $working->get($previous));
        $this->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('new.png')])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $working->assertMissing($previous);
        $working->assertExists($student->fresh()->profile_photo_path);
    }

    public function test_replacements_from_two_loaded_instances_remove_the_file_actually_replaced(): void
    {
        $first = $this->student();
        $other = $first->fresh();
        $photos = app(ProfilePhotoService::class);
        $photos->store($first, UploadedFile::fake()->image('uno.png'));
        $photos->store($other, UploadedFile::fake()->image('dos.jpg'));

        $this->assertSame([$other->fresh()->profile_photo_path], Storage::disk('local')->allFiles());
    }

    private function payload(array $extra = []): array
    {
        $notice = PrivacyNotice::first() ?? PrivacyNotice::create([
            'version' => '1.0',
            'content' => 'Aviso vigente.',
            'published_at' => now()->subMinute(),
        ]);

        return array_merge([
            'privacy_notice_id' => (string) $notice->id,
            'first_name' => 'Ana',
            'last_name' => 'López',
            'email' => 'alumna@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'accepts_privacy_notice' => '1',
        ], $extra);
    }

    private function student(): User
    {
        return $this->user('student', uniqid('alumno-', true).'@example.test');
    }

    private function user(string $role, string $email): User
    {
        return User::create([
            'role' => $role,
            'first_name' => 'Ana',
            'last_name' => 'López',
            'email' => $email,
            'phone' => '5512345678',
            'password' => 'Demo1234',
            'is_active' => true,
            'two_factor_verified_at' => now(),
        ]);
    }
}
