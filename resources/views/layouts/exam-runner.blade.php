{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Layout: exam-runner.blade.php (MPW-V3 §7.2, §7.7, §8.10.2, ADR-020, ADR-042) --}}
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Presentando examen') · A-Code Solutions</title>
    <link rel="icon" type="image/png" href="{{ asset('images/branding/favicon-32.png') }}" sizes="32x32">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com/3.4.13"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui'],
                        mono: ['Fira Code', 'ui-monospace', 'SFMono-Regular'],
                    },
                    colors: {
                        'acode-navy': '#142B4A',
                        'acode-primary': '#142B4A',
                        'acode-primary-dark': '#0E1F36',
                        'acode-blue': '#2563A6',
                        'acode-tech': '#2563A6',
                        'acode-tech-dark': '#1D4F85',
                        'acode-cyan': '#16A6A1',
                        'acode-accent': '#16A6A1',
                        'acode-accent-dark': '#11807C',
                        'acode-warning': '#F4B942',
                        'acode-warning-dark': '#D97706',
                        'acode-danger': '#DC2626',
                        'acode-danger-dark': '#B91C1C',
                        'acode-surface': '#E9F0F5',
                        'acode-ink': '#0F172A',
                        acode: {
                            navy: '#142B4A',
                            primary: '#142B4A',
                            'primary-dark': '#0E1F36',
                            blue: '#2563A6',
                            tech: '#2563A6',
                            'tech-dark': '#1D4F85',
                            cyan: '#16A6A1',
                            accent: '#16A6A1',
                            'accent-dark': '#11807C',
                            warning: '#F4B942',
                            'warning-dark': '#D97706',
                            danger: '#DC2626',
                            'danger-dark': '#B91C1C',
                            surface: '#E9F0F5',
                            ink: '#0F172A',
                        },
                    },
                },
            },
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js" defer></script>
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('js/alerts.js') }}"></script>
</head>
<body class="bg-slate-50 font-sans text-acode-ink min-h-screen flex flex-col select-none antialiased">
    {{-- Encabezado libre de distracciones (Distraction-Free) --}}
    <header class="sticky top-0 z-40 h-14 bg-acode-navy text-white shadow-md border-b border-white/10 select-none">
        <div class="max-w-4xl mx-auto px-4 h-full flex items-center justify-between">
            <div class="flex items-center gap-3">
                {{-- Logotipo oficial para fondo oscuro (MPW-V3 §8.1) --}}
                <img src="{{ asset('images/branding/logo-fondo-claro.png') }}" alt="A-Code Solutions" class="h-8 w-auto object-contain">
                <span aria-hidden="true" class="h-6 w-px bg-white/20"></span>
                <span class="text-xs text-white/70">Modo de evaluación supervisada</span>
            </div>

            @auth
                <div class="flex items-center gap-2">
                    <span class="text-xs text-white/80 font-medium">{{ auth()->user()->full_name }}</span>
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" title="Sesión activa y monitoreada"></span>
                </div>
            @endauth
        </div>
    </header>

    <main class="flex-1 max-w-4xl w-full mx-auto px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-xl border border-acode-accent/30 bg-acode-accent/10 text-acode-primary px-4 py-3 text-sm flex items-center gap-2">
                <x-icon name="success" class="w-5 h-5 text-acode-accent shrink-0" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-acode-danger/30 bg-acode-danger/10 text-acode-danger px-4 py-3 text-sm">
                <div class="flex items-center gap-1.5 font-semibold mb-1">
                    <x-icon name="warning" class="w-4 h-4 shrink-0" />
                    <span>Revisa lo siguiente:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- Protección anti-trampa y sensores de ventana --}}
    <script>
        // Bloqueo de historial y navegación popstate (ADR-020)
        history.pushState(null, '', location.href);
        window.addEventListener('popstate', function () {
            history.pushState(null, '', location.href);
            if (typeof AcodeAlert !== 'undefined') {
                AcodeAlert.warning('Navegación restringida', 'No está permitido regresar a reactivos anteriores o salir del flujo con el botón Atrás del navegador.');
            }
        });

        // Sensor anti-fraude de pérdida de foco o cambio de pestaña (MPW-V3 §7.7, ADR-042, RNF-SEG-001)
        let examNavigationTarget = null;
        let leavingForExamAction = false;

        function submitExamForm(form) {
            examNavigationTarget = form.action;
            form.submit();
        }

        function goToExamQuestion(url, click) {
            if (click) {
                if (click.ctrlKey || click.metaKey || click.shiftKey || click.altKey) return;
                click.preventDefault();
            }
            examNavigationTarget = new URL(url, location.href).href;
            location.assign(examNavigationTarget);
        }

        window.addEventListener('submit', (event) => {
            if (!event.defaultPrevented && event.target.matches('form[data-exam-navigation]')) {
                examNavigationTarget = event.target.action;
            }
        });
        // Una navegación que sustituya o aborte el envío pierde su destino autorizado.
        window.navigation?.addEventListener('navigate', (event) => {
            if (examNavigationTarget !== event.destination.url) examNavigationTarget = null;
        });
        window.navigation?.addEventListener('navigateerror', () => { examNavigationTarget = null; });
        // Esperar al reemplazo del documento mantiene activo el sensor durante una petición lenta.
        window.addEventListener('pagehide', () => {
            leavingForExamAction = examNavigationTarget !== null;
        });
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted) return;
            examNavigationTarget = null;
            leavingForExamAction = false;
        });

        let focusLossWarnings = 0;
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden' && !leavingForExamAction) {
                // Continúa desde el total del intento: cada pregunta carga una página nueva.
                focusLossWarnings = Math.max(focusLossWarnings, Number(window.acodeIncidentCount) || 0) + 1;
                window.acodeIncidentCount = focusLossWarnings;
                console.warn(`A-Code Anti-Cheat: Pérdida de foco detectada (${focusLossWarnings}).`);
                if (typeof AcodeAlert !== 'undefined') {
                    AcodeAlert.warning(
                        'Alerta de Supervisión Anti-Trampa',
                        `Se ha detectado un cambio de pestaña o ventana (${focusLossWarnings}). Esta incidencia ha sido registrada en tu intento de examen.`
                    );
                }

                if (window.acodeIncidentEndpoint) {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

                    fetch(window.acodeIncidentEndpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ incident_type: 'tab_switch' }),
                        keepalive: true
                    })
                        .then((response) => response.json().catch(() => null))
                        .then((data) => {
                            if (data && Number.isInteger(data.incidents_count)) window.acodeIncidentCount = data.incidents_count;
                            if (data && data.cancelled === true && data.redirect_url) {
                                if (typeof AcodeAlert !== 'undefined') {
                                    AcodeAlert.error(
                                        'Intento cancelado por límite de incidentes',
                                        'Has superado el máximo permitido de cambios de pestaña o ventana durante el examen. Serás redirigido al resumen de tu intento.'
                                    ).then(() => {
                                        window.location.href = data.redirect_url;
                                    });
                                } else {
                                    window.location.href = data.redirect_url;
                                }
                            }
                        })
                        .catch(() => {});
                }
            }
        });
    </script>

    <x-submit-guard />
    @stack('scripts')
</body>
</html>
