# ADR-062 — Aislamiento de la auditoría funcional local

> **Estado:** Aplicado en la auditoría local\
> **Fecha:** 28 de noviembre de 2026

## 1. Contexto

La comprobación inicial de Laravel encontró la base de desarrollo como conexión efectiva, Gemini como evaluador y recursos públicos en las vistas. Probar el alta de usuarios, la purga de comprobantes o el reinicio de tablas de PHPUnit en esas condiciones habría afectado datos compartidos o generado tráfico externo. La auditoría se detuvo antes de iniciar los recorridos funcionales.

## 2. Decisión

- **Comprobar el destino antes de escribir (regla 0).** Se levantó un proyecto Compose de auditoría con su propio volumen PostgreSQL. La web usó `acs_audit_web` en modo `local` y PHPUnit usó `acs_audit_suite` en modo `testing`. Desde cada conexión de Laravel se verificaron `current_database()`, `current_user` y el permiso `CONNECT`. Cada rol tenía acceso únicamente a su propia base de las dos. El código de la aplicación se montó en solo lectura. [Configuración de PHPUnit](../../phpunit.xml)
- **Confinar las integraciones.** La web entregó el segundo factor a un buzón SMTP local y publicó los eventos en un Reverb local. La suite usó correo en memoria y cola síncrona. Se eligió el evaluador `mock`, sin clave de Gemini, la pasarela simulada y la verificación manual de cédulas. FCM quedó desactivado. Los puntos de entrada del entorno se publicaron en la interfaz de loopback. [Selección de proveedores](../../app/Providers/AppServiceProvider.php) · [Configuración de servicios](../../config/services.php)
- **Probar las pantallas con sus dependencias.** Un proxy local sirvió los scripts, estilos y fuentes usados por las vistas, generó los QR y limitó las conexiones del navegador al entorno de auditoría. Se comprobaron el acceso a `/login`, la carga de sus recursos y el transporte WebSocket. El informe distingue los recorridos de navegador, las respuestas HTTP, las observaciones en la base y las pruebas PHPUnit. [Vista de ingreso y dependencias](../../resources/views/layouts/guest.blade.php) · [Componente QR](../../resources/views/components/group/qr-modal.blade.php)

## 3. Consecuencias y verificación

La suite pudo recrear sus tablas mientras la base web conservaba los expedientes y los intentos necesarios para repetir los recorridos. Las conclusiones sobre correo, IA, verificación de cédula y pagos están limitadas a los servicios locales utilizados.

En **UI-020**, una docente ficticia aprobada completó el segundo factor, eligió la prueba gratuita y volvió a entrar a sus grupos tras recargar. La base registró una elección de Freemium y cero transacciones de pago. **UI-021** verificó el zoom nativo de Chromium al 200 %. [Selección inicial de plan](ADR-060_Overlay_Bloqueante_Seleccion_Planes_Dashboard_y_Normalizacion_Cuotas.md) · [Regresión de teclado y zoom](ADR-066_Acceso_por_Teclado_al_Control_de_Contrasena.md)

El dictamen fue **apto en el entorno local para los flujos verificados**. La matriz final registró 3.138 casos, con 3.104 aprobados, 34 no aplicables, cero fallidos y cero bloqueados. La suite de cierre registró 625 pruebas aprobadas y 4.628 aserciones sobre la copia de trabajo, que incluía cambios locales previos en privacidad, segundo factor y la prueba de Reverb. Los informes y las capturas de esa ejecución se conservaron como evidencia local.
