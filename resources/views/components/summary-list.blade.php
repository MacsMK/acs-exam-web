{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Componente: x-summary-list (MPW-V3 §7.3) --}}
<dl {{ $attributes->class(['grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr))]']) }}>
    {{ $slot }}
</dl>
