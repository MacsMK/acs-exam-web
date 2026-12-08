{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Vista: teacher/ai-credits/purchase.blade.php (MPW-V3 §7.3, RF-IAR-008) --}}
@extends('layouts.app')

@section('title', 'Comprar créditos de IA')

@section('content')
<div class="mx-auto max-w-2xl space-y-5"
     x-data="acodeSubscriptionPayment(@js([
        'defaultHolder' => $teacher->full_name,
        'paymentMethod' => 'card',
        'cardHolderName' => (string) old('card_holder_name', $teacher->full_name),
     ]))" x-on:pageshow.window="isSubmitting = false">
    <x-page-header title="Comprar créditos de IA" :institutional="true">
        <x-slot:actions>
            <x-button :href="route('teacher.ai-credits.index')" variant="neutral">Volver a Créditos de IA</x-button>
        </x-slot:actions>
    </x-page-header>
    <x-card padding="p-4 sm:p-6">
        <form method="POST" action="{{ route('teacher.ai-credits.purchase.store') }}" class="space-y-4" @submit="beginPayment($event)" data-validation-es>
            @csrf
            @if ($errors->any())
                <div x-ref="paymentError" role="alert" tabindex="-1" class="rounded-lg border border-acode-danger p-3 text-sm text-acode-danger">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            <p class="text-sm text-slate-700">
                Cada paquete incluye <strong>{{ $creditsPerPack }} créditos</strong> por <strong>${{ $pricePerPack }} MXN</strong>.
                Los créditos comprados no caducan y se usan cuando se agota la cuota mensual de tu plan {{ $package->name }}.
            </p>
            <x-form.group name="packs" field-id="packs" label="Cantidad de paquetes" required>
                <x-form.input id="packs" name="packs" type="number" min="1" :max="$maxPacks" step="1" :value="old('packs', 1)" required />
            </x-form.group>
            <x-subscription.card-fields :recurring="false" />
            <x-button type="submit" variant="primary" loading-when="isSubmitting" x-bind:disabled="isSubmitting">Comprar créditos</x-button>
        </form>
    </x-card>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/subscription-payment.js') }}"></script>
@endpush
