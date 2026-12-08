{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/subscription/renewal-card.blade.php (MPW-V3 §7.3, §7.8.2, §8.5, RF-SUS-005, ADR-058, ADR-071) --}}
{{-- Formulario para autorizar o sustituir la tarjeta de renovación, con consentimiento expreso del titular. --}}
@extends('layouts.app')

@section('title', 'Tarjeta de renovación')

@section('content')
@php
    $title = $subscription->renewsAutomatically() ? 'Cambiar tarjeta' : 'Autorizar tarjeta';
    $nextAmount = $subscription->plan_change_status === \App\Models\TeacherSubscription::CHANGE_SCHEDULED
        ? $subscription->scheduled_monthly_price
        : $subscription->subscriptionPackage->monthly_price;
@endphp
<div class="mx-auto max-w-2xl space-y-5"
     x-data="acodeSubscriptionPayment(@js([
        'defaultHolder' => $teacher->full_name,
        'paymentMethod' => 'card',
        'cardHolderName' => (string) old('card_holder_name', $teacher->full_name),
     ]))" x-on:pageshow.window="isSubmitting = false">
    <x-page-header :title="$title" :institutional="true">
        <x-slot:actions>
            <x-button :href="route('teacher.subscription.index')" variant="neutral">Volver a Mi suscripción</x-button>
        </x-slot:actions>
    </x-page-header>
    <x-card padding="p-4 sm:p-6">
        <form method="POST" action="{{ route('teacher.subscription.card.update') }}" class="space-y-4" @submit="beginPayment($event)" data-validation-es>
            @csrf
            @method('PUT')
            <input type="hidden" name="card_context" value="{{ $subscription->renewalCardContext() }}">
            @if ($errors->any())
                <div x-ref="paymentError" role="alert" tabindex="-1" class="rounded-lg border border-acode-danger p-3 text-sm text-acode-danger">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            @if ($subscription->renewsAutomatically())
                <p class="text-sm">Tarjeta actual: <strong>{{ $subscription->maskedCard() }}</strong></p>
            @endif
            <p class="text-sm text-slate-700">La pasarela simulada autorizará una tarjeta para la próxima renovación de
                <strong>${{ number_format((float) $nextAmount, 2) }} MXN</strong>. Autorizar la tarjeta hoy es gratuito.</p>
            <x-subscription.card-fields :consent-required="true" />
            <x-button type="submit" variant="primary" loading-when="isSubmitting" x-bind:disabled="isSubmitting">Guardar tarjeta</x-button>
        </form>
    </x-card>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/subscription-payment.js') }}"></script>
@endpush
