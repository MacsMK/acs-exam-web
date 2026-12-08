{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: auth/reset-password.blade.php (MPW-V3 §7.3, §7.8.2, §8.5, ADR-022, ADR-066) --}}
@extends('layouts.guest')

@section('title', 'Restablecer Contraseña')

@section('content')
    <div class="mb-5">
        <h1 class="text-xl font-bold text-acode-primary tracking-tight">Restablecer Contraseña</h1>
        <p class="text-xs text-slate-500 mt-1">
            Captura tu nueva contraseña de acceso (mínimo 8 caracteres).
        </p>
    </div>

    <form method="POST" action="{{ route('password.update') }}" class="space-y-4" data-validation-es>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-form.group name="email" label="Correo electrónico institucional" required>
            <x-form.input
                type="email"
                name="email"
                value="{{ old('email', $email) }}"
                required
                autofocus
                prefixIcon="user"
                placeholder="usuario@acode.solutions"
            />
        </x-form.group>

        {{-- Nueva contraseña con alternador de visibilidad accesible por teclado (ADR-066) --}}
        <div x-data="{ showPass: false }">
            <x-form.group name="password" label="Nueva contraseña" required>
                <div class="relative w-full">
                    <x-form.input
                        id="password"
                        type="password"
                        ::type="showPass ? 'text' : 'password'"
                        name="password"
                        required
                        minlength="8"
                        prefixIcon="lock"
                        placeholder="Mínimo 8 caracteres"
                        class="pr-10"
                    />
                    <button
                        type="button"
                        @click="showPass = !showPass"
                        class="absolute inset-y-0 right-0 px-3 flex items-center rounded-md text-slate-500 hover:text-acode-tech transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-acode-primary"
                        aria-controls="password"
                        aria-label="Mostrar u ocultar contraseña"
                        aria-pressed="false"
                        :aria-pressed="showPass.toString()"
                    >
                        <x-icon name="eye" class="w-5 h-5" x-show="!showPass" />
                        <x-icon name="eyeSlash" class="w-5 h-5" x-show="showPass" x-cloak />
                    </button>
                </div>
            </x-form.group>
        </div>

        {{-- Confirmar nueva contraseña (ADR-066) --}}
        <div x-data="{ showConfirm: false }">
            <x-form.group name="password_confirmation" label="Confirmar contraseña" required>
                <div class="relative w-full">
                    <x-form.input
                        id="password_confirmation"
                        type="password"
                        ::type="showConfirm ? 'text' : 'password'"
                        name="password_confirmation"
                        required
                        minlength="8"
                        prefixIcon="lock"
                        placeholder="Repite tu nueva contraseña"
                        class="pr-10"
                    />
                    <button
                        type="button"
                        @click="showConfirm = !showConfirm"
                        class="absolute inset-y-0 right-0 px-3 flex items-center rounded-md text-slate-500 hover:text-acode-tech transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-acode-primary"
                        aria-controls="password_confirmation"
                        aria-label="Mostrar u ocultar confirmación de contraseña"
                        aria-pressed="false"
                        :aria-pressed="showConfirm.toString()"
                    >
                        <x-icon name="eye" class="w-5 h-5" x-show="!showConfirm" />
                        <x-icon name="eyeSlash" class="w-5 h-5" x-show="showConfirm" x-cloak />
                    </button>
                </div>
            </x-form.group>
        </div>

        <div class="pt-2">
            <x-button type="submit" variant="primary" size="md" class="w-full">
                Guardar nueva contraseña
            </x-button>
        </div>
    </form>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center text-xs text-slate-500">
        <a href="{{ route('auth.login.show') }}" class="text-acode-tech font-semibold hover:underline">
            ← Volver a Iniciar Sesión
        </a>
    </div>
@endsection
