{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: admin/privacy/index.blade.php (MPW-V3 §4.1.2, RF-ADM-016) --}}
@extends('layouts.app')
@section('title', 'Aviso de privacidad')
@section('content')
    <x-section-header
        title="Aviso de privacidad"
        :subtitle="$current ? 'Versión vigente: ' . $current->version . ' · desde ' . $current->published_at->format('d/m/Y H:i') : 'Aún no hay una versión vigente'"
    />
    <x-card>
        <form method="post" action="{{ route('admin.privacy.store') }}" class="grid gap-3" data-validation-es>
            @csrf
            <label>Versión <input name="version" maxlength="20" required value="{{ old('version') }}"></label>
            <label>Entrada en vigor <input type="datetime-local" name="published_at" required value="{{ old('published_at') }}"></label>
            <label>Texto del aviso <textarea name="content" class="w-full" rows="8" required>{{ old('content') }}</textarea></label>
            <p class="text-xs text-slate-600">Las versiones anteriores se conservan. Una versión con fecha futura entra en vigor en esa fecha.</p>
            <button type="submit" class="acode-button">Publicar versión</button>
        </form>
    </x-card>
    @foreach ($versions as $version)
        <details class="my-3"><summary>{{ $version->version }} · Vigencia desde {{ $version->published_at->format('d/m/Y H:i') }}@if ($current?->is($version)) · Vigente @endif</summary>
            <p class="whitespace-pre-line">{{ $version->content }}</p>
        </details>
    @endforeach
    {{ $versions->links() }}
@endsection
