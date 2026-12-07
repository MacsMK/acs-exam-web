<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        AdminPrivacyNoticeTest.php
 * Ubicación:      tests/Feature/Admin/AdminPrivacyNoticeTest.php
 * Requerimiento:  RF-ADM-016
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 07/12/2026
 * Descripción:    Verifica que el superadministrador publique versiones del
 *                 aviso de privacidad conservando las anteriores y su
 *                 entrada en vigor, y que otros roles no puedan hacerlo.
 * ============================================================================
 */

namespace Tests\Feature\Admin;

use App\Models\PrivacyNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPrivacyNoticeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Una nueva versión se publica sin modificar las anteriores y entra en vigor en su fecha.
     *
     * @return void
     */
    public function test_super_admin_publishes_versions_and_keeps_previous_ones(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $previous = PrivacyNotice::create([
            'version' => '1.0',
            'content' => 'Aviso anterior',
            'published_at' => now()->subMonth(),
        ]);

        $this->actingAs($admin)->get(route('admin.privacy.index'))
            ->assertOk()
            ->assertSee('Versión vigente: 1.0');

        $this->actingAs($admin)->post(route('admin.privacy.store'), [
            'version' => '2.0',
            'content' => 'Aviso nuevo',
            'published_at' => now()->addWeek()->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('admin.privacy.index'));

        $this->assertSame('Aviso anterior', $previous->fresh()->content);
        $this->assertSame(2, PrivacyNotice::count());
        $this->assertSame('1.0', PrivacyNotice::current()?->version);

        $this->actingAs($admin)->from(route('admin.privacy.index'))->post(route('admin.privacy.store'), [
            'version' => '2.0',
            'content' => '',
            'published_at' => '',
        ])->assertSessionHasErrors([
            'version' => 'La versión ya está registrada',
            'content' => 'El campo texto del aviso es obligatorio',
            'published_at' => 'El campo entrada en vigor es obligatorio',
        ]);
    }

    /**
     * Un docente no puede consultar ni publicar versiones del aviso.
     *
     * @return void
     */
    public function test_teacher_cannot_publish_privacy_notice(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)->get(route('admin.privacy.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('admin.privacy.store'), [
            'version' => '9.0',
            'content' => 'No autorizado',
            'published_at' => now()->format('Y-m-d\TH:i'),
        ])->assertForbidden();
        $this->assertSame(0, PrivacyNotice::count());
    }
}
