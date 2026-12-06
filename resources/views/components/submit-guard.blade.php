{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Componente: x-submit-guard (MPW-V3 §7.3, ACT-WEB-063) --}}
<script>
    // Un formulario enviado ignora el segundo clic mientras el servidor responde, para no duplicar registros.
    (() => {
        if (window.acodeSubmitGuard) {
            return;
        }
        window.acodeSubmitGuard = true;

        const LOCK_MS = 10000;
        const isGuarded = (form) => form instanceof HTMLFormElement
            && form.method.toLowerCase() === 'post'
            && !form.hasAttribute('target')
            && !form.hasAttribute('data-allow-resubmit');

        // Fase de captura: el envío repetido se detiene antes de llegar a cualquier otro manejador.
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!isGuarded(form)) {
                return;
            }
            if (Date.now() - Number(form.dataset.submittedAt ?? 0) < LOCK_MS) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);

        // Solo se bloquea el formulario cuando el envío realmente navega (no lo canceló una validación ni un envío asíncrono).
        window.addEventListener('submit', (event) => {
            const form = event.target;
            if (!event.defaultPrevented && isGuarded(form)) {
                form.dataset.submittedAt = String(Date.now());
                form.setAttribute('aria-busy', 'true');
            }
        });

        // Al volver con el botón Atrás la página restaurada vuelve a permitir el envío.
        window.addEventListener('pageshow', () => {
            document.querySelectorAll('form[data-submitted-at]').forEach((form) => {
                delete form.dataset.submittedAt;
                form.removeAttribute('aria-busy');
            });
        });
    })();
</script>
