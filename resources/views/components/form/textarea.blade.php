{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Componente: x-form.textarea (MPW-V3 §7.3, §8.5) --}}
@props([
    'name' => null,
    'id' => null,
    'rows' => 4,
    'mono' => false,
    'hasError' => false,
    'disabled' => false,
    'accessible' => false,
])

@php
    $isInvalid = $hasError || ($name && $errors->has($name));

    $normalBorderClass = $accessible ? 'border-slate-500' : 'border-slate-300';
    $placeholderClass = $accessible ? 'placeholder-slate-500' : 'placeholder-slate-400';
    $borderClasses = $isInvalid
        ? 'border-acode-danger text-slate-900 focus:ring-2 focus:ring-acode-danger focus:border-acode-danger'
        : $normalBorderClass . ' text-slate-800 focus:ring-2 focus:ring-acode-tech focus:border-acode-tech';
@endphp

<textarea
    @if ($name) name="{{ $name }}" @endif
    @if ($id ?? $name) id="{{ $id ?? $name }}" @endif
    rows="{{ $rows }}"
    {{ $disabled ? 'disabled' : '' }}
    {{ $attributes->merge([
        'aria-invalid' => $accessible && $isInvalid ? 'true' : null,
        'class' => 'w-full rounded-lg border px-3.5 py-2 text-sm bg-white transition-colors focus:outline-none disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed ' . ($mono ? 'font-mono ' : 'font-sans ') . $borderClasses . ' ' . $placeholderClass,
    ]) }}
>{{ $slot }}</textarea>
