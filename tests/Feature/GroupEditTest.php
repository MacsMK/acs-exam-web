<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        GroupEditTest.php
 * Ubicación:      tests/Feature/GroupEditTest.php
 * Requerimiento:  RF-GRU-001, RF-GRU-003 (ACT-WEB-020, BD01-2026-032)
 * Autor:          Meneses Mendoza Elizabeth
 * Versión:        1.0.0
 * Fecha Creación: 22/11/2026
 * Descripción:    Descripción opcional al crear un grupo y modificación de
 *                 nombre, materia y descripción solo en grupos activos y por
 *                 el docente que los administra.
 * ============================================================================
 */

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SubscriptionPackageSeeder::class);
    }

    public function test_teacher_creates_a_group_with_optional_description(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)
            ->post(route('groups.store'), [
                'name' => 'Auditoría 9A',
                'subject' => 'Auditoría de Sistemas',
                'description' => 'Turno matutino',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('acs_groups', [
            'teacher_id' => $teacher->id,
            'name' => 'Auditoría 9A',
            'description' => 'Turno matutino',
        ]);
    }

    public function test_teacher_edits_name_subject_and_description_of_an_active_group(): void
    {
        $teacher = $this->teacher();
        $group = $this->group($teacher, false);

        $this->actingAs($teacher)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertSee('Editar grupo');

        $this->actingAs($teacher)
            ->put(route('groups.update', $group), [
                'edit_version' => $group->fresh()->edit_version,
                'name' => 'Auditoría 9B',
                'subject' => '',
                'description' => 'Grupo de recuperación',
            ])
            ->assertRedirect(route('groups.show', $group))
            ->assertSessionHas('status');

        $group->refresh();
        $this->assertSame('Auditoría 9B', $group->name);
        $this->assertNull($group->subject);
        $this->assertSame('Grupo de recuperación', $group->description);
        $this->assertSame('FOLIO123', $group->access_folio);
    }

    public function test_stale_edit_preserves_the_committed_fields_and_returns_the_submitted_draft(): void
    {
        $teacher = $this->teacher();
        $group = $this->group($teacher, false)->fresh();
        $edit = route('groups.edit', $group);
        $update = route('groups.update', $group);
        $original = ['name' => $group->name, 'subject' => 'Actualizada', 'edit_version' => $group->edit_version];

        // Conservar la sesión del navegador también en el GET posterior a la redirección.
        $this->withCookie(config('session.cookie'), Str::random(40));
        $this->actingAs($teacher)->from($edit)->put($update, $original)->assertSessionHasNoErrors();
        $stale = array_merge($original, ['subject' => null, 'description' => 'Turno tarde']);
        $this->from($edit)->put($update, $stale)
            ->assertRedirect($edit)->assertSessionHasErrors('edit_version')->assertSessionHasInput('description', 'Turno tarde');
        $this->get($edit)->assertOk()->assertSeeText('Datos de tu envío anterior')->assertSeeText('Turno tarde');
        $stored = $group->fresh();
        $this->assertSame('Actualizada', $stored->subject);
        $this->assertNull($stored->description);
        $this->put($update, array_merge($stale, ['edit_version' => $stored->edit_version, 'subject' => $stored->subject]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Turno tarde', $group->fresh()->description);
        $this->assertSame('Actualizada', $group->fresh()->subject);
    }

    public function test_an_old_edit_form_without_a_version_keeps_the_existing_group_even_at_version_zero(): void
    {
        $teacher = $this->teacher();
        $group = $this->group($teacher, false);
        $this->actingAs($teacher)->put(route('groups.update', $group), ['name' => 'Captura antigua'])
            ->assertRedirect(route('groups.edit', $group))->assertSessionHasErrors('edit_version');
        $this->assertSame($group->name, $group->fresh()->name);
        $this->assertSame(0, $group->fresh()->edit_version);
    }

    public function test_replaying_creation_after_using_the_trial_group_returns_the_same_group(): void
    {
        $teacher = $this->teacher();
        $payload = ['name' => 'Único', 'creation_key' => (string) Str::uuid()];
        $this->actingAs($teacher)->post(route('groups.store'), $payload)->assertSessionHasNoErrors();
        $group = $teacher->groupsAsTeacher()->sole();
        $this->post(route('groups.store'), $payload)->assertRedirect(route('groups.show', $group))->assertSessionHasNoErrors();
        $this->assertSame($group->id, $teacher->groupsAsTeacher()->sole()->id);
    }

    public function test_replayed_creation_preserves_the_draft_and_only_prepares_another_form_on_request(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher)->withCookie(config('session.cookie'), Str::random(40));
        $store = route('groups.store');
        $original = ['name' => 'Primer grupo', 'subject' => 'Física', 'creation_key' => (string) Str::uuid()];
        $this->post($store, $original)->assertSessionHasNoErrors();
        $group = $teacher->groupsAsTeacher()->sole();
        $this->put(route('groups.update', $group), ['name' => 'Nombre vigente', 'edit_version' => $group->edit_version])
            ->assertSessionHasNoErrors();

        $this->post($store, $original)->assertRedirect(route('groups.show', $group));
        $this->get(route('groups.show', $group))->assertSeeText('Nombre vigente')->assertSeeText('Primer grupo');
        $changed = array_merge($original, ['name' => 'Otro grupo', 'description' => 'Turno nuevo']);
        $this->post($store, $changed)->assertRedirect(route('groups.show', $group));
        $this->get(route('groups.show', $group))->assertSeeText('Otro grupo')->assertSeeText('Turno nuevo')
            ->assertSeeText('Abrir una nueva alta con estos datos');
        $this->assertSame('Nombre vigente', $teacher->groupsAsTeacher()->sole()->name);

        $this->post($store, ['prepare_new_form' => '1', 'name' => 'Otro grupo', 'subject' => 'Física', 'description' => 'Turno nuevo'])
            ->assertRedirect(route('groups.create'))->assertSessionHasInput('name', 'Otro grupo');
        $this->get(route('groups.create'))->assertOk()->assertSee('Otro grupo')->assertSeeText('Turno nuevo')
            ->assertDontSee($original['creation_key']);
        $this->assertSame($group->id, $teacher->groupsAsTeacher()->sole()->id);
    }

    public function test_closed_group_cannot_be_edited(): void
    {
        $teacher = $this->teacher();
        $group = $this->group($teacher, true);

        $this->actingAs($teacher)
            ->get(route('groups.edit', $group))
            ->assertRedirect(route('groups.show', $group))
            ->assertSessionHasErrors('group');

        $this->actingAs($teacher)
            ->put(route('groups.update', $group), ['name' => 'Otro nombre'])
            ->assertSessionHasErrors('group');

        $this->assertSame('Auditoría 9A', $group->fresh()->name);
    }

    public function test_another_teacher_cannot_edit_the_group(): void
    {
        $group = $this->group($this->teacher(), false);

        $status = $this->actingAs($this->teacher())
            ->put(route('groups.update', $group), ['name' => 'Intruso'])
            ->getStatusCode();

        // 403 por la verificación de propiedad o 404 si el ámbito global oculta el grupo
        $this->assertContains($status, [403, 404]);
        $this->assertSame('Auditoría 9A', $group->fresh()->name);
    }

    public function test_description_longer_than_500_characters_is_rejected(): void
    {
        $teacher = $this->teacher();
        $group = $this->group($teacher, false);

        $this->actingAs($teacher)
            ->put(route('groups.update', $group), [
                'name' => 'Auditoría 9A',
                'description' => str_repeat('a', 501),
            ])
            ->assertSessionHasErrors('description');
    }

    private function group(User $teacher, bool $closed): Group
    {
        return Group::create([
            'teacher_id' => $teacher->id,
            'name' => 'Auditoría 9A',
            'access_folio' => 'FOLIO123',
            'is_closed' => $closed,
            'closed_at' => $closed ? now() : null,
        ]);
    }

    private function teacher(): User
    {
        return User::create([
            'role' => 'teacher',
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => uniqid('teacher-', true).'@example.test',
            'phone' => '5512345678',
            'password' => 'Demo1234',
            'is_active' => true,
            'two_factor_verified_at' => now(),
        ]);
    }
}
