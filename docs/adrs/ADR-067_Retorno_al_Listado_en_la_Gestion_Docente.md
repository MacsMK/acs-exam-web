# ADR-067 — Retorno al listado tras gestionar una cuenta docente

> **Estado:** Aceptado\
> **Fecha:** 28 de noviembre de 2026\
> **Implementación:** `8693a75`\
> **Complementa:** [ADR-045 · Panel del superadministrador](ADR-045_Arquitectura_SaaS_Flujo_WhatsApp_y_Panel_Superadministrador_RW05.md) y [ADR-057 · Verificación docente y purga del comprobante](ADR-057_Verificacion_Identidad_Docente_Hibrida_y_Purga_LFPDPPP.md)

## 1. Contexto y problemática

El superadministrador podía abrir el comprobante de una docente desde el listado. Esa vista previa hacía un `GET` y Laravel guardaba su URL como la última visitada de la sesión. Si el navegador omitía la cabecera `Referer`, el `back()` posterior al formulario redirigía al comprobante. La operación ya se había registrado cuando el administrador recibía la respuesta.

| Acción realizada después de abrir el comprobante | Resultado anterior |
| --- | --- |
| Aprobar o rechazar una solicitud | El dictamen purgaba el archivo. Al seguir la redirección, el navegador recibía HTTP 404. |
| Suspender, reactivar o asignar un plan | Con el archivo presente, el navegador recibía la imagen con HTTP 200 y perdía de vista la confirmación. Si otra sesión dictaminaba y purgaba el comprobante entre la vista previa y el envío, recibía HTTP 404. |

## 2. Decisión de arquitectura

Tras completar cualquiera de las cinco acciones, el controlador responde con HTTP 302 a la ruta `admin.teachers.index` y guarda en la sesión el mensaje `status` de la operación. El listado muestra esa confirmación una vez. El destino queda definido en el servidor y es independiente del historial del navegador. [Controlador de gestión docente](../../app/Http/Controllers/AdminTeacherController.php)

Los formularios de cada fila incorporan a la URL de la acción la búsqueda, los filtros de estado y verificación y, a partir de la segunda página, el número de página. El controlador sólo traslada al listado los valores escalares de `search`, `status`, `verification` y `page`. [Formularios del listado](../../resources/views/admin/teachers/index.blade.php)

## 3. Consecuencias y verificación

El administrador puede continuar en el listado filtrado incluso cuando cambia el estado de la fila. Por ejemplo, al aprobar desde «Pendientes», ve la confirmación en ese listado y encuentra a la docente bajo «Verificados». El comprobante sigue su ciclo de purga al dictaminar.

- **UI-019 y UI-022.** Tras abrir el comprobante, aprobación y rechazo devolvieron el listado filtrado con su mensaje. La base aislada registró un único dictamen por expediente y la purga del archivo. El rechazo conservó el motivo. [Pruebas del flujo de verificación](../../tests/Feature/Auth/TeacherVerificationFlowTest.php)
- **UI-023 a UI-025.** La auditoría aislada probó seis escenarios por acción. Antes del cambio, seis devolvieron la imagen, seis terminaron en 404 tras una purga intercalada y seis controles llegaron al listado. Después, los 18 llegaron al listado filtrado con HTTP 200 y la confirmación correspondiente. La prueba permanente abre la imagen antes de cada envío y comprueba el destino, el mensaje y el estado final de la cuenta y del plan. [Pruebas de administración](../../tests/Feature/Admin/SuperAdminManagementTest.php)
