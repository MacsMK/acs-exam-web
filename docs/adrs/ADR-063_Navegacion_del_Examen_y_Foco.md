# ADR-063 — Navegación del examen y registro de pérdidas de foco

> **Estado:** Aceptado
>
> **Fecha:** 28 de noviembre de 2026
>
> **Implementación:** `637810f`
>
> **Complementa:** [ADR-020 sobre el flujo de examen](ADR-020_Sistema_Diseno_Blade_Layout_Exam_Runner_y_Anti_Trampa.md) y [ADR-043 sobre la supervisión pasiva](ADR-043_Proctoring_Pasivo_y_Sensores_Anti_Trampa_frente_a_Biometria_Camara_LFPDPPP.md).

## 1. Contexto

Al contestar desde una sola pestaña, Chromium ocultaba el documento anterior al cargar el siguiente reactivo. El sensor contaba ese cambio de visibilidad como un incidente. En el examen auditado, que permitía tres incidentes, la cuarta respuesta provocaba la cancelación del intento y una calificación de cero.

## 2. Decisión

El formulario o enlace del examen indica el destino de la navegación. El sensor espera a que el navegador emita `pagehide` para reconocer que se está sustituyendo el documento por una acción del examen. Hasta ese momento, cambiar de pestaña genera un incidente, incluso mientras se espera la respuesta del servidor. Al restaurar el documento desde la caché de navegación se reinicia ese estado. [Sensor en el layout del examen](../../resources/views/layouts/exam-runner.blade.php)

La misma regla se aplica al avance secuencial, al envío por tiempo agotado, a la entrega confirmada y al cambio de pregunta en navegación libre. El servidor decide la cancelación cuando el contador supera el límite configurado para ese examen. [Formulario secuencial](../../resources/views/exams/take-exam.blade.php) · [Cronómetro](../../resources/views/components/exam/timer.blade.php) · [Navegación libre](../../resources/views/exams/free-answer-form.blade.php) · [Registro de incidentes](../../app/Services/AttemptService.php)

## 3. Consecuencias y verificación

Toda acción nueva del examen que reemplace el documento debe indicar su destino al sensor. La prueba de regresión necesita un navegador que cambie realmente de pestaña para comprobar el orden de los eventos. La prueba HTTP del servidor cubre el conteo y el umbral de cancelación. [Prueba del límite de incidentes](../../tests/Feature/WebExamIncidentAndErrorsTest.php)

En los casos locales UI-010 y UI-011, dos intentos de cinco preguntas terminaron con cinco respuestas, cero incidentes y 10/10. El examen de demostración con preguntas de distintos tipos también quedó entregado con cinco respuestas y cero incidentes. En los controles con una confirmación cancelada o un envío demorado, el cuarto cambio real de pestaña sí canceló el intento configurado con un máximo de tres.
