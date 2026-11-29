<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        ProfilePhotoService.php
 * Ubicación:      app/Services/ProfilePhotoService.php
 * Requerimiento:  RF-AUT-008, RF-AUT-009
 * Actividad:      ACT-WEB-038
 * Autor:          Meneses Mendoza Elizabeth (A-Code Solutions)
 * Versión:        1.0.0
 * Fecha Creación: 19/11/2026
 * Descripción:    Guarda la fotografía opcional del estudiante en el disco
 *                 privado (no accesible por URL pública) y decide quién
 *                 puede consultarla: el propio usuario, el superadministrador
 *                 y los docentes de los grupos a los que pertenece.
 * ============================================================================
 */

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class ProfilePhotoService
{
    public const DISK = 'local';

    public const DIRECTORY = 'profile-photos';

    /**
     * Guarda la fotografía y la asocia a la cuenta, reemplazando la anterior.
     */
    public function store(User $user, UploadedFile $photo): void
    {
        DB::transaction(function () use ($user, $photo): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $directory = self::DIRECTORY.'/'.$owner->id;
            $name = Str::uuid().'.'.$photo->extension();
            $path = $directory.'/'.$name;
            $previous = $owner->profile_photo_path;

            // También compensa el archivo si falla el registro o el envío de 2FA en la transacción exterior.
            DB::afterRollBack(fn () => $this->removeFile($path));

            try {
                $stored = $photo->storeAs($directory, $name, self::DISK);
                $complete = $stored === $path && Storage::disk(self::DISK)->size($path) === filesize($photo->getPathname());
            } catch (FilesystemException $e) {
                report($e);
                $complete = false;
            }

            if (! $complete) {
                throw ValidationException::withMessages([
                    'photo' => 'No se pudo guardar la fotografía. Vuelve a seleccionarla e inténtalo de nuevo.',
                ]);
            }

            $owner->forceFill(['profile_photo_path' => $path])->save();
            if (filled($previous)) {
                DB::afterCommit(fn () => $this->removeFile($previous));
            }

            $user->setAttribute('profile_photo_path', $path)->syncOriginalAttribute('profile_photo_path');
        });
    }

    private function removeFile(string $path): void
    {
        try {
            if (! Storage::disk(self::DISK)->delete($path)) {
                Log::warning('No se pudo retirar el archivo privado de una fotografía de perfil.', ['path' => $path]);
            }
        } catch (FilesystemException $e) {
            report($e);
        }
    }

    /**
     * Indica si el usuario autenticado puede ver la fotografía de la cuenta.
     */
    public function canView(User $viewer, User $owner): bool
    {
        if ($viewer->id === $owner->id || $viewer->role === 'super_admin') {
            return true;
        }

        if ($viewer->role !== 'teacher') {
            return false;
        }

        return $owner->groupsAsStudent()
            ->withoutGlobalScopes()
            ->where('acs_groups.teacher_id', $viewer->id)
            ->exists();
    }
}
