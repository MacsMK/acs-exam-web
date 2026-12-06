# ADR-068 — Vigencia del aviso de privacidad en la web y la API

> **Estado:** Verificado en local, pendiente de integración
>
> **Fecha:** 28 de noviembre de 2026
>
> **Complementa:** [ADR-031 sobre el aviso versionado en el registro web](ADR-031_Registro_Web_con_Aviso_de_Privacidad_Versionado_y_Sesion_2FA_Pendiente.md) y [ADR-034 sobre la consulta pública móvil](ADR-034_Aviso_de_Privacidad_Publico_para_el_Registro_Movil.md).

## 1. Contexto

Una versión del aviso se puede preparar con una fecha de publicación futura. La consulta del registro web tenía en cuenta esa fecha, pero otras pantallas elegían la fila con la fecha más reciente. Durante ese intervalo la portada, la API y el registro podían mostrar o asociar textos distintos.

## 2. Decisión

El modelo centraliza la selección en `PrivacyNotice::current()`. Un aviso entra en vigor cuando `published_at` es menor o igual a la hora de consulta. Entre los avisos vigentes se elige el de fecha más reciente y, en caso de empate, el de mayor identificador. Los registros sin fecha quedan fuera de la selección. [Modelo del aviso](../../app/Models/PrivacyNotice.php)

La portada, la página del aviso, la consulta pública de la API y las operaciones de consulta y aceptación con sesión usan ese criterio. En el registro web se comprueba el identificador del aviso mostrado. En el registro móvil se resuelve el aviso vigente al recibir la aceptación. [Portada](../../app/Http/Controllers/LandingController.php) · [Página del aviso](../../app/Http/Controllers/WebPrivacyController.php) · [API de privacidad](../../app/Http/Controllers/Api/V1/PrivacyController.php) · [Servicio de registro](../../app/Services/AuthService.php)

## 3. Consecuencias y verificación

Si solo existen avisos programados, la consulta pública móvil responde HTTP 404. El alta móvil que declara aceptar el aviso devuelve HTTP 422 con el error en `accepts_privacy_notice`, y se revierte la creación de la cuenta. Las pruebas cubren la selección con avisos vigentes y futuros, la aceptación autenticada y la ausencia de filas de usuario y aceptación tras el error. [Pruebas del aviso público y del registro](../../tests/Feature/Api/PublicPrivacyNoticeTest.php)

En la revalidación local previa a la auditoría funcional pasaron siete escenarios de vigencia, incluido el control. Con una publicación programada para el día siguiente, el navegador mostró la versión vigente 2.1 en la página legal (NAV-008) y la API pública devolvió esa misma versión con HTTP 200 (NAV-010).
