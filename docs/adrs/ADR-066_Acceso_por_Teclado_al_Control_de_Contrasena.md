# ADR-066 — Acceso por teclado al control de visibilidad de la contraseña

> **Estado:** Aceptado
>
> **Fecha:** 28 de noviembre de 2026
>
> **Implementación:** `637810f`
>
> **Casos de auditoría:** `UI-016` (teclado) y `UI-021` (zoom nativo)
>
> **Relacionado:** [ADR-022 — Componentes Blade](ADR-022_Biblioteca_Componentes_Atomicos_Blade_UI_Kit_A_Code.md)

## 1. Contexto

En el acceso web, al pulsar Tab desde la contraseña, el foco pasaba directamente a «Continuar». El botón de visibilidad tenía `tabindex="-1"` y quedaba fuera del recorrido. Una persona que navegaba con teclado podía enviar el formulario, pero carecía de acceso al control para revisar lo que había escrito.

## 2. Decisión

El servidor entrega la contraseña enmascarada desde el primer renderizado mediante `type="password"`. El botón «Mostrar u ocultar contraseña» es un `button` de tipo `button`, ocupa su lugar natural entre el campo y «Continuar» y muestra un contorno al recibir el foco por teclado. El navegador se encarga de activarlo con Espacio o Enter.

Alpine conserva un solo estado de visibilidad. Al activarse el botón, ese estado actualiza el tipo del campo y `aria-pressed`, cuyo valor inicial es `false`. El nombre accesible se mantiene estable y `aria-controls="password"` identifica el campo asociado. [Formulario de acceso](../../resources/views/auth/login.blade.php)

## 3. Consecuencias y verificación

El usuario puede mostrar y volver a ocultar lo escrito manteniendo el valor y el foco en el botón. La siguiente pulsación de Tab llega a «Continuar». La prueba de renderizado comprueba el tipo inicial del campo, el estado accesible y que el botón admita el foco por teclado. [Prueba de renderizado](../../tests/Feature/FrontendViewRenderingTest.php)

En la auditoría aislada, `UI-016` verificó la secuencia Tab, Espacio, Enter y Tab a 390, 640 y 1280 px. En `UI-021` se repitió el recorrido en dos perfiles nuevos de Chromium con el zoom nativo al **200 %**. El área disponible pasó de 1280 a 640 px CSS, el formulario se pudo recorrer sin desplazamiento horizontal y el navegador volvió al 100 % al terminar.
