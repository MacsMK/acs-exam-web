{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: auth/forgot-password.blade.php (MPW-V3 §7.3, §7.8.2, §8.5, ADR-022) --}}
@extends('layouts.guest')

@section('title', 'Recuperar Contraseña')

@section('content')
    <div class="mb-5">
        <h1 class="text-xl font-bold text-acode-primary tracking-tight">Recuperar Contraseña</h1>
        <p class="text-xs text-slate-500 mt-1">
            Ingresa tu correo electrónico institucional y te enviaremos un enlace temporal para restablecer tu contraseña.
        </p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4" data-validation-es>
        @csrf

        <x-form.group name="email" label="Correo electrónico institucional" required>
            <x-form.input
                type="email"
                data-validation-subject="El correo electrónico"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                prefixIcon="user"
                placeholder="usuario@acode.solutions"
            />
        </x-form.group>

        <div class="pt-2">
            <x-button type="submit" variant="primary" size="md" class="w-full">
                Enviar enlace de recuperación
            </x-button>
        </div>
    </form>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center text-xs text-slate-500">
        <a href="{{ route('auth.login.show') }}" class="text-acode-tech font-semibold hover:underline">
            ← Volver a Iniciar Sesión
        </a>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/form-validation.js') }}" defer></script>
@endpush
