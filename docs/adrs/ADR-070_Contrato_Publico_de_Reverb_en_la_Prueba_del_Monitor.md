# ADR-070 — Contrato público de Reverb en la prueba del monitor docente

> **Estado:** Verificado localmente. La actualización de la prueba está pendiente de integración.\
> **Fecha:** 28 de noviembre de 2026\
> **Complementa:** [ADR-042 · Monitoreo en vivo con Laravel Reverb](ADR-042_Monitoreo_En_Vivo_WebSockets_Laravel_Reverb_y_Eventos_Examen.md)

## 1. Contexto y problemática

El tablero ya entrega los parámetros de conexión del navegador en el bloque JSON `exam-monitor-data`. Una prueba histórica todavía buscaba declaraciones JavaScript con variables y comillas concretas. Esa expectativa podía fallar aunque el cliente recibiera los datos necesarios. [Vista del monitor](../../resources/views/exams/monitor.blade.php) · [Lector de la configuración en el navegador](../../public/js/exam-monitor.js)

## 2. Decisión de arquitectura

La prueba de la página docente lee del HTML el elemento `script` de tipo `application/json` con ese identificador, decodifica su contenido y compara los cinco valores de `realtime` que usa el navegador. Comprueba si Reverb está habilitado (`enabled`), la clave pública (`key`), el servidor (`host`), el puerto (`port`) y el uso de TLS (`useTls`). Configura dos nombres de servidor distintos para detectar si la página entrega por error la dirección interna de publicación al navegador. [Controlador del monitor](../../app/Http/Controllers/ExamMonitorController.php) · [Pruebas del monitor](../../tests/Feature/Realtime/ExamMonitoringReverbTest.php)

## 3. Consecuencias y verificación

La prueba sólo requiere renderizar el tablero para su docente y leer el JSON. La entrega de eventos por WebSocket y la autorización de canales tienen un alcance distinto. La revalidación local sobre `a4208a6` con cambios pendientes registró el caso del monitor (`PHP-367`) como aprobado. La modificación pendiente se limita al archivo de pruebas.
