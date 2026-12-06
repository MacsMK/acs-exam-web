# ADR-064 — Control de versiones al editar grupos y altas idempotentes

> **Estado:** Aceptado
>
> **Fecha:** 28 de noviembre de 2026
>
> **Implementación:** `637810f`
>
> **Complementa:** [ADR-040 sobre el control transaccional de cuotas](ADR-040_Servicio_Transaccional_Limites_Cuotas_SaaS.md).

## 1. Contexto

Dos sesiones de un docente podían abrir el mismo grupo. Si una cambiaba la materia y la otra guardaba una descripción desde su copia anterior, el segundo guardado restauraba la materia antigua. En el alta, reenviar el formulario tras una demora podía crear dos grupos y consumir otra plaza de la cuota.

## 2. Decisión

1. **Edición.** Cada formulario lleva la versión de los datos que se mostraron (`edit_version`). Dentro de una transacción, el servicio bloquea la fila del grupo, comprueba que siga activo y compara la versión recibida con la vigente. Solo incrementa la versión al guardar cambios efectivos. Si falta la versión o está desactualizada, la web vuelve a edición con los valores vigentes y muestra al docente su borrador para que elija qué reaplicar. Una petición que solicita JSON en esa ruta recibe HTTP 409 por el conflicto. [Servicio de grupos](../../app/Services/GroupEnrollmentService.php) · [Controlador web](../../app/Http/Controllers/GroupController.php) · [Formulario de edición](../../resources/views/groups/edit.blade.php)

2. **Alta.** Cada formulario nuevo recibe un UUID. La base impone unicidad sobre el docente y el resumen SHA-256 de la clave (`creation_key`). Con la fila del docente bloqueada, el servicio busca el grupo asociado antes de evaluar la cuota. Un reenvío devuelve el grupo que ya se creó y muestra los valores reenviados, incluso si el docente los modificó tras usar el botón Atrás. Si ese grupo fue retirado, se solicita abrir una nueva alta. Para crear otro grupo intencionalmente, el docente puede abrir otro formulario con los datos del reenvío y confirmar su creación. [Solicitud de alta](../../app/Http/Requests/GroupStoreRequest.php) · [Formulario de alta](../../resources/views/groups/create.blade.php) · [Detalle del grupo](../../resources/views/groups/show.blade.php)

## 3. Consecuencias y verificación

La migración inicializa los grupos existentes con versión cero y permite una clave de creación nula en las filas históricas. Un formulario antiguo de edición, incluso en versión cero, requiere revisar el borrador. Para las altas antiguas sin UUID, la clave se deriva de la sesión, el nombre, la materia y la descripción. Dos envíos idénticos de ese formulario en la misma sesión identifican una sola operación. [Migración de grupos](../../database/migrations/2026_11_28_000001_bd01_2026_047_add_form_concurrency_to_acs_groups.php)

En las regresiones locales con dos docentes, cada uno conservó el cambio de materia de la primera sesión y pudo reaplicar la descripción de la segunda. Tanto el envío simultáneo como el reintento tras una demora dieron un solo grupo por formulario. Abrir una nueva alta permitió crear otro con los mismos datos. La suite incluye los conflictos de versión, los formularios heredados, el reenvío tras consumir la cuota de prueba y la recuperación del borrador. [Pruebas de edición y alta](../../tests/Feature/GroupEditTest.php)
