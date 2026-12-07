<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** Formatos del comprobante docente admitidos en la carga y el almacenamiento privado. */
final class TeacherVerificationDocument implements ValidationRule
{
    public const MAX_KIB = 5120;

    public const FORMAT_MESSAGE = 'El comprobante de acreditación docente no tiene un formato válido';

    public const SIZE_MESSAGE = 'El tamaño del comprobante de acreditación docente debe ser menor o igual que 5 MB';

    /** La primera extensión de cada formato es la que se utiliza en el disco privado. */
    private const EXTENSIONS_BY_MIME = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ];

    /** @return list<string> */
    public static function acceptedExtensions(): array
    {
        return array_merge(...array_values(self::EXTENSIONS_BY_MIME));
    }

    public static function storageExtension(?string $mime): ?string
    {
        return self::EXTENSIONS_BY_MIME[$mime][0] ?? null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! in_array(
            strtolower($value->getClientOriginalExtension()),
            self::EXTENSIONS_BY_MIME[$value->getMimeType()] ?? [],
            true,
        )) {
            $fail(self::FORMAT_MESSAGE);
        }
    }
}
