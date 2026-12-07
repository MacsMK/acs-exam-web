# Correcciones del flujo de validación docente

**Proyecto** `acs-exam-web` · **Fecha del registro** 7 de diciembre de 2026

Este registro sigue el recorrido desde el alta y la acreditación hasta la operación académica y el cobro del siguiente periodo. Reúne las decisiones de producto, las rutas web y de API, las modificaciones de esquema y las comprobaciones en navegador y PostgreSQL realizadas en desarrollo local.

| Para consultar | Sección |
| --- | --- |
| Registro, acreditación, cuenta y acciones del superadministrador | [Acreditación y asignación de planes](#acreditación-y-asignación-de-planes) · [Rutas de registro y administración](#rutas-operativas) |
| Cómo se detectaron los defectos y cómo se comprobaron los arreglos | [Auditoría y pruebas visibles](#auditoría-y-pruebas-visibles) |
| Grupos, calificaciones y presentación de exámenes | [Grupos y calificaciones](#grupos-matrículas-y-calificaciones) · [Exámenes y plazos](#publicación-y-entrega-de-exámenes) · [API móvil y monitor](#contrato-móvil-y-monitor-docente) |
| Reactivos, importaciones, recuperación de cuenta y mensajes de formulario | [Banco y acceso](#banco-de-reactivos-y-recuperación-de-cuenta) |
| Cupos, tarjeta, reducción de plan y corte de cobro | [Pagos y planes docentes](#pagos-y-planes-docentes) |
| Entorno, datos conservados y alcance pendiente | [Cierre de la verificación](#cierre-de-la-verificación) |

## Acreditación y asignación de planes

- La revisión detectó que el listado mostraba **Asignar plan** en todas las filas y Laravel permitía asignar un paquete a un docente pendiente. Si se marcaba **Pagado**, el sistema registraba como completada la elección del plan antes de aprobar la acreditación. Una prueba existente esperaba ese resultado.
- Blade muestra la acción y el formulario cuando la cuenta está **activa y acreditada**, hay paquetes habilitados y el docente carece de suscripción o tiene una asignación pendiente de pago. Laravel comprueba los requisitos dentro de la misma transacción que escribe la suscripción. Las cuentas pendientes, rechazadas o suspendidas reciben un rechazo de la operación. Una suscripción ya establecida se consulta desde **Consultar operaciones**.
- La asignación administrativa admite **Pendiente de pago** o **Pago confirmado**. Un paquete pendiente carece de fecha de vencimiento y deja abierta la elección inicial del docente. El formulario pide seleccionar el paquete y, si hay una asignación pendiente con un paquete disponible, lo vuelve a mostrar seleccionado.
- **Pago confirmado** exige un folio de contratación registrado como pagado y vigente, correspondiente al mismo docente y paquete. Laravel vincula esa transacción a la suscripción, calcula el mes de vigencia desde la fecha del pago y completa la elección inicial. La bitácora conserva el vínculo con la transacción. El formulario pide confirmar la asignación antes de guardarla.

## Suspensión de cuenta e impago

| Acción | Dónde | Efecto |
| --- | --- | --- |
| **Suspender cuenta** | Gestión de Docentes | Bloquea el inicio de sesión y revoca los tokens. Registra administrador, fecha, motivo y estado de acceso. Los cobros de una suscripción domiciliada siguen su propio ciclo. |
| **Reactivar cuenta** | Gestión de Docentes | Recupera la posibilidad de iniciar sesión. La acreditación y el estado de la suscripción siguen gobernando el acceso a las herramientas docentes. La acción registra el motivo de la reactivación. |
| **Suspender suscripción por impago** | Consultar operaciones → Suscripción y pagos | Está disponible para una suscripción actual vencida de un docente acreditado, una vez concluido el periodo de reintentos aplicable. Registra el motivo y la fecha, conserva el paquete y la vigencia registrada, y restringe sus capacidades. Con una cuenta habilitada, el docente puede regularizar el pago. |

Los formularios tienen confirmaciones con el nombre de la operación. El cambio de acceso fija un estado explícito. Repetir la misma solicitud de suspensión conserva la cuenta suspendida y genera un único registro de cambio.

## Textos y datos del panel

- La fila de una solicitud pendiente distingue **Acreditación pendiente**, cuenta habilitada **Solo verificación** y **Sin plan** cuando no hay suscripción. Si existe un registro previo, lo identifica como **Plan registrado sin acreditación**. Un docente verificado que aún debe elegir ve **Plan o prueba por elegir**.
- El listado y el detalle muestran el estado de la suscripción y el del pago, además de la fecha de fin de vigencia y el cobro previsto cuando corresponde. El detalle muestra las operaciones de pago con fecha, concepto, paquete, importe, estado, folio y medio enmascarado.
- La pantalla de verificación, el diálogo administrativo y el correo de aprobación explican el paso siguiente. Tras aprobar la acreditación, el docente puede elegir la prueba gratuita o contratar un plan si aún tiene pendiente esa elección. El canje de un código institucional vigente sigue siendo una vía de acreditación.

## Correo en el registro de docentes y alumnos

- La validación definitiva usa el formato RFC de Laravel y Egulias (`email:rfc`) junto con [ExactEmailDomain](../../app/Rules/ExactEmailDomain.php). La primera propuesta usaba `email:rfc,dns`. La implementación verifica el dominio completo después de **@** sin recurrir a los dominios padre. Convierte dominios internacionalizados a ASCII con IDNA y consulta registros MX, A o AAAA. Un MX nulo indica que el dominio no recibe correo y se rechaza. Un subdominio inexistente se rechaza aunque su dominio padre exista.
- El correo sigue siendo obligatorio, admite hasta 255 caracteres y debe ser único al completar el alta. Se aceptan dominios personales e institucionales que pasen la comprobación. Se conserva el mensaje «El correo electrónico no tiene un formato válido». El DNS comprueba el dominio. La verificación posterior por código sigue comprobando el acceso al buzón en el flujo por correo. Una falla temporal de DNS puede requerir un nuevo intento.
- En el asistente docente, **Continuar** envía una petición JSON al validador previo con CSRF. Una respuesta `204` permite avanzar al paso de acreditación. Un `422` muestra el error en el campo y mantiene el paso 1. El envío definitivo vuelve a validar el correo y comprueba la unicidad. La comprobación previa se limita a formato y dominio.
- En el alta web de alumnos, **Continuar** envía el formulario de registro. El mismo control del dominio exacto se aplica del lado del servidor en ese envío. Un fallo devuelve al formulario con el mensaje de validación y el alta válida pasa a la verificación por código. Ambos registros tienen la misma regla en sus respectivas rutas de API.
- Los casos automatizados de correo incluyen dominios reservados como `.invalid`, subdominios inexistentes y direcciones duplicadas. La simulación DNS y la excepción para direcciones `.test` se aplican en la infraestructura de PHPUnit. [Clase base de pruebas](../../tests/TestCase.php)

## Institución, comprobante y código de invitación

- El [FormRequest compartido](../../app/Http/Requests/TeacherEvidenceRequest.php) y el [componente Blade compartido](../../resources/views/components/form/teacher-evidence.blade.php) aplican las mismas reglas en ambos formularios docentes. En la vía documental y en el reenvío se exige el nombre de la institución y el archivo. El nombre se recorta, admite hasta 150 caracteres y requiere al menos una letra. Admite acentos y signos habituales en nombres como «CBTis N° 122». El formato del nombre se valida de forma automática y la institución declarada se coteja con el comprobante durante el dictamen. La cédula profesional continúa como dato opcional de siete u ocho dígitos.
- Se aceptan PDF, JPG/JPEG y PNG de hasta 5 MB. La interfaz informa del límite y muestra el nombre y el tamaño del archivo elegido. Laravel comprueba que la extensión corresponda al tipo MIME detectado por el servidor. Cambiar la extensión de un archivo de otro tipo no supera esa regla. [Regla del comprobante](../../app/Rules/TeacherVerificationDocument.php)
- La invitación institucional sigue disponible desde el registro y mediante canje posterior desde el panel de verificación. El enlace `/register/docente?codigo=…` puede prellenar el código. La vía por invitación comprueba su vigencia y cupo y acredita al docente sin exigir institución ni archivo en el formulario. Un código válido evita la inspección documental. El canje posterior purga la evidencia previa cuando corresponde. [ADR-057](../adrs/ADR-057_Verificacion_Identidad_Docente_Hibrida_y_Purga_LFPDPPP.md)

## Inspección local y vista previa administrativa

1. El registro web, el registro por API y el reenvío llaman a un solo [servicio de inspección](../../app/Services/Verification/TeacherEvidencePreview.php). El análisis ocurre antes de crear el expediente de alta o de cambiar el expediente rechazado a pendiente. Un fallo de inspección conserva el estado y permite adjuntar otro comprobante o reintentar, según el mensaje recibido.
2. ClamAV analiza el archivo original. FreshClam actualiza las firmas. Si el antivirus da paso al archivo, un proceso aislado convierte cada página visible del PDF en imagen o decodifica el JPG o PNG estático. El modelo `AdamCodd/vit-base-nsfw-detector` se ejecuta en CPU con ONNX Runtime y clasifica la imagen o todas las páginas con umbral predeterminado de `0.5`. Una página marcada bloquea el comprobante completo. Se trata de una estimación visual que también puede marcar desnudez artística. [Analizador](../../docker/teacher-evidence/scanner.py) · [Conversor](../../docker/teacher-evidence/renderer.py)
3. Cuando pasan ambos filtros, el sistema crea un PNG o un PDF compuesto por imágenes y guarda la vista previa en el disco privado bajo `teacher-verifications/{id}/previews/`. El superadministrador la solicita expresamente desde **Ver vista previa del comprobante**. La ruta autoriza el rol, verifica el archivo y registra la visualización en bitácora. Para expedientes anteriores que todavía contienen el original, la ruta lo inspecciona al solicitar la vista previa y entrega únicamente el resultado procesado.
4. El superadministrador coteja la identidad y la institución y dicta la aprobación o el rechazo. El dictamen o el canje de un código purgan la evidencia según el flujo de retención. Los rechazos del analizador distinguen malware, contenido marcado y archivo ilegible. Si el filtro visual marca el archivo, el formulario muestra «El comprobante de acreditación docente no superó la revisión de contenido. Adjunta otro archivo». Una indisponibilidad técnica devuelve un aviso para reintentar.

## Prevención de envíos duplicados

- **Enviar solicitud** se deshabilita al comenzar un envío válido en el registro docente y en el reenvío. Con comprobante muestra **Analizando comprobante…** y, a los ocho segundos, **Seguimos revisando tu comprobante…**. Con código muestra **Enviando solicitud…** y, si sigue pendiente a los ocho segundos, **Seguimos procesando tu registro…**. El indicador de espera se conserva y el botón admite que el texto se distribuya en varias líneas en móviles.
- También se evita un segundo envío con Enter durante la espera. Al restaurar la página con **Atrás**, el botón recupera su texto inicial y permite un nuevo intento. Durante el paso 1, Enter activa la comprobación del correo antes de avanzar.
- Laravel impide solicitudes concurrentes mediante el [middleware de envíos duplicados](../../app/Http/Middleware/PreventConcurrentDuplicateSubmissions.php). El alta web toma un bloqueo por sesión y correo normalizado para ambas vías. El reenvío usa el identificador del docente. El intento simultáneo recibe un aviso y el bloqueo se libera al concluir. Esta protección evita que se repita el análisis o se consuma un código dos veces por el mismo envío.

## Rutas operativas

| Método y ruta | Nombre | Función |
| --- | --- | --- |
| `GET /register/docente` | `auth.register.teacher.show` | Abre el asistente y admite prellenado con `?codigo=…`. |
| `POST /register/docente/validar-correo` | `auth.register.teacher.email.validate` | Valida el correo antes del paso 2. Límite de 15 solicitudes por minuto. |
| `POST /register/docente` | `auth.register.teacher.store` | Alta web con comprobante o código. Límite de 10 solicitudes por minuto. |
| `GET /register/alumno` | `auth.register.student.show` | Abre el formulario de alta de alumnos. |
| `POST /register/alumno` | `auth.register.student.store` | Valida el correo exacto al pulsar **Continuar** y procesa el alta. |
| `POST /api/v1/auth/register/teacher` | `api.v1.auth.register.teacher` | Alta por API con la validación compartida y la inspección cuando se adjunta un comprobante para la vía documental. |
| `POST /api/v1/auth/register/student` | `api.v1.auth.register.student` | Alta de alumnos por API con la misma regla de correo. |
| `GET /verificar-codigo/{user}` y `POST /verificar-codigo` | `auth.verify-2fa.show` y `auth.verify-2fa.store` | Muestran y procesan la verificación por código del flujo web. |
| `GET /docente/verificacion` | `teacher.verification.status` | Muestra el estado de acreditación del docente autenticado. |
| `POST /docente/verificacion/reenviar` | `teacher.verification.resubmit` | Recibe la institución y el nuevo comprobante de una solicitud rechazada. |
| `POST /docente/verificacion/canjear-codigo` | `teacher.verification.redeem-code` | Canjea una invitación desde el panel docente. |
| `GET /admin/docentes` | `admin.teachers.index` | Listado y acciones de acreditación del superadministrador. |
| `GET /admin/docentes/{teacher}/verificacion/documento` | `admin.teachers.verification.document` | Entrega la vista previa privada bajo demanda. |
| `POST /admin/docentes/{teacher}/verificacion/aprobar` | `admin.teachers.verification.approve` | Aprueba la acreditación y purga la evidencia. |
| `POST /admin/docentes/{teacher}/verificacion/rechazar` | `admin.teachers.verification.reject` | Registra el motivo, notifica y purga la evidencia. |
| `GET /admin/invitaciones` y `POST /admin/invitaciones` | `admin.invitations.index` y `admin.invitations.store` | Consultan y crean invitaciones institucionales. |
| `POST /admin/invitaciones/{invitationCode}/toggle` | `admin.invitations.toggle` | Revoca o reactiva una invitación. |
| `POST /admin/invitaciones/{invitationCode}/enviar` | `admin.invitations.send-email` | Envía por correo la invitación. |
| `GET /admin/docentes/{teacher}/operaciones` | `admin.operations.teacher` | Muestra el detalle operativo, los pagos y la gestión de impago. |
| `POST /admin/docentes/{teacher}/assign` | `admin.teachers.assign` | Asigna un plan a un docente elegible. |
| `PATCH /admin/docentes/{teacher}/estado` | `admin.teachers.status` | Fija explícitamente el estado de acceso. Sustituye el antiguo `POST /admin/docentes/{teacher}/toggle`. |
| `POST /admin/docentes/{teacher}/suscripcion/suspender` | `admin.teachers.subscription.suspend` | Suspende la suscripción por impago. |

El listado de estudiantes se consultó como parte de la revisión de alcance. Vive en `GET /admin/estudiantes` (`admin.students.index`), con controlador en [AdminOperationsController](../../app/Http/Controllers/AdminOperationsController.php) y [vista administrativa propia](../../resources/views/admin/operations/students.blade.php). Sigue disponible de forma independiente de Gestión de Docentes. La **Lista maestra**, fila 202, lo identifica como **RF-ADM-002** y pide mostrar al superadministrador datos básicos y el estado de las cuentas, excluyendo preguntas, respuestas y calificaciones. [Rutas web](../../routes/web.php) · [Rutas API](../../routes/api.php)

## Operación y ajuste de rendimiento

El [proyecto Compose auxiliar](../../compose.evidence.yaml) aloja `evidence-scanner` y `evidence-clamav` en red privada. Laravel obtiene la URL y su tiempo máximo de espera de [la configuración de servicios](../../config/services.php). Dentro de esa red, `GET /health` comprueba la disponibilidad del servicio y `POST /inspect` analiza el archivo. Una respuesta satisfactoria incluye `X-Evidence-Inspection: passed`. Para el entorno oficial Sail de tres servicios se documentó también el despliegue del analizador y de ClamAV como servicios del anfitrión Linux. [Receta nativa](inspeccion-docente-nativa.md)

| Variable | Valor de ejemplo | Función |
| --- | --- | --- |
| `TEACHER_EVIDENCE_SCANNER_URL` | `http://evidence-scanner:8080` | URL privada que utiliza Laravel. |
| `TEACHER_EVIDENCE_SCANNER_TIMEOUT` | `60` | Segundos máximos que espera Laravel. El analizador aplica su propio presupuesto de 45 segundos por archivo. |
| `TEACHER_EVIDENCE_THREADS` | `4` | Hilos de cálculo del modelo ONNX. Admite enteros positivos y se aplica al recrear el contenedor o reiniciar el servicio nativo. |

El analizador auxiliar pasó de 2 a **4 CPU** de cuota y quedó activo con cuatro hilos. El cambio acelera el servicio que comparten el registro y el reenvío, con el mismo modelo, umbral y revisión de todas las páginas. ClamAV y la vía por invitación conservan sus controles. [Variables de ejemplo](../../.env.example) · [ADR-057](../adrs/ADR-057_Verificacion_Identidad_Docente_Hibrida_y_Purga_LFPDPPP.md)

| Archivo sintético | 2 CPU y 2 hilos | 4 CPU y 4 hilos | Reducción |
| --- | ---: | ---: | ---: |
| JPG | 0,745 s | 0,620 s | 16,8 % |
| PDF de una página | 0,738 s | 0,626 s | 15,2 % |
| PDF de cinco páginas | 2,694 s | 2,402 s | 10,8 % |

Medianas de siete intentos por caso con documentos equivalentes y el servicio ya cargado. La duración abarca la llamada de inspección desde Laravel hasta la recepción de la vista previa. La carga desde el navegador y el resto del registro quedan fuera de esta medición. En la medición preliminar de un PDF de cinco páginas, la revisión visual ocupó cerca del 83 % del tiempo. Ese resultado orientó el ajuste de CPU e hilos.

## Archivos de registro, acreditación e inspección

| Archivo | Cambio |
| --- | --- |
| [RegisterController.php](../../app/Http/Controllers/Auth/RegisterController.php) y [ValidateTeacherRegistrationEmailRequest.php](../../app/Http/Requests/ValidateTeacherRegistrationEmailRequest.php) | Incorporan la comprobación de correo previa al paso 2 docente. |
| [RegisterTeacherRequest.php](../../app/Http/Requests/RegisterTeacherRequest.php) y [RegisterStudentRequest.php](../../app/Http/Requests/RegisterStudentRequest.php) | Aplican formato RFC y DNS del dominio exacto en el alta. |
| [register-teacher.blade.php](../../resources/views/auth/register-teacher.blade.php) y [status.blade.php](../../resources/views/teacher/verification/status.blade.php) | Comparten campos documentales y mensajes de espera. La primera integra la comprobación con **Continuar**. |
| [TeacherEvidenceRequest.php](../../app/Http/Requests/TeacherEvidenceRequest.php), [ResubmitTeacherVerificationRequest.php](../../app/Http/Requests/ResubmitTeacherVerificationRequest.php) y [TeacherVerificationDocument.php](../../app/Rules/TeacherVerificationDocument.php) | Unifican las reglas de institución, archivo y metadatos y restringen el reenvío a solicitudes rechazadas. |
| [AuthService.php](../../app/Services/AuthService.php), [TeacherEvidencePreview.php](../../app/Services/Verification/TeacherEvidencePreview.php) y [TeacherVerificationService.php](../../app/Services/TeacherVerificationService.php) | Comparten el análisis privado y controlan la persistencia, el acceso y la purga de la vista previa. |
| [admin/teachers/index.blade.php](../../resources/views/admin/teachers/index.blade.php) y [AdminTeacherController.php](../../app/Http/Controllers/AdminTeacherController.php) | Solicitan y sirven la vista previa con autorización cuando el superadministrador decide abrirla. |
| [compose.yaml](../../compose.yaml), [compose.evidence.yaml](../../compose.evidence.yaml) y [Dockerfile del analizador](../../docker/teacher-evidence/Dockerfile) | Conectan los servicios por una red privada e instalan el modelo local con su versión y suma SHA-256 fijadas. |

## Archivos de la intervención administrativa

La intervención modificó 14 archivos existentes y añadió dos solicitudes de validación de Laravel.

| Archivo | Tipo | Cambio realizado |
| --- | --- | --- |
| [AdminTeacherController.php](../../app/Http/Controllers/AdminTeacherController.php) | Modificado | Recibe el estado de cuenta y su motivo mediante un `FormRequest`. Delega la suspensión por impago a una acción propia y devuelve al detalle de operaciones. |
| [AdminOperationsController.php](../../app/Http/Controllers/AdminOperationsController.php) | Modificado | Carga la suscripción actual y pagina las operaciones de pago del docente para mostrar el estado y los folios en el detalle. |
| [AssignTeacherPackageRequest.php](../../app/Http/Requests/AssignTeacherPackageRequest.php) | Modificado | Limita la asignación a `pending` y `paid`. Exige `payment_reference` cuando se declara pago confirmado y aporta mensajes en español. |
| [SetTeacherAccountStatusRequest.php](../../app/Http/Requests/SetTeacherAccountStatusRequest.php) | Nuevo | Valida el estado explícito `active` o `suspended` y exige el motivo. Autoriza al superadministrador. |
| [SuspendTeacherSubscriptionRequest.php](../../app/Http/Requests/SuspendTeacherSubscriptionRequest.php) | Nuevo | Valida el identificador de la suscripción y el motivo del impago. Autoriza al superadministrador. |
| [User.php](../../app/Models/User.php) | Modificado | Incorpora `canAssignSubscriptionPackage()` para aplicar la elegibilidad en Blade y en el servicio. |
| [TeacherSubscription.php](../../app/Models/TeacherSubscription.php) | Modificado | Define cuándo se permite suspender por impago y cómo presentar por separado el estado del servicio y el del pago. Ajusta la fecha de cobro según el estado. |
| [TeacherVerificationService.php](../../app/Services/TeacherVerificationService.php) | Modificado | Comprueba la acreditación y el acceso antes de asignar, valida y vincula el folio, registra las operaciones por separado y ajusta el correo de aprobación. El listado carga la suscripción más reciente. |
| [routes/web.php](../../routes/web.php) | Modificado | Introduce `PATCH /admin/docentes/{teacher}/estado` para fijar el estado de cuenta y `POST /admin/docentes/{teacher}/suscripcion/suspender` para impago. Mantiene la ruta de asignación con sus nuevas validaciones. |
| [admin/teachers/index.blade.php](../../resources/views/admin/teachers/index.blade.php) | Modificado | Adapta el listado al estado docente, condiciona ambos controles de asignación, añade etiquetas y confirmaciones específicas y captura el motivo de acceso y el folio de pago. |
| [admin/operations/teacher.blade.php](../../resources/views/admin/operations/teacher.blade.php) | Modificado | Añade **Suscripción y pagos**, el historial de operaciones y el formulario condicionado de suspensión por impago. |
| [teacher/verification/status.blade.php](../../resources/views/teacher/verification/status.blade.php) | Modificado | Cambia el paso final a elección de plan o prueba y ajusta el texto de espera, aprobación y canje de código. |
| [SuperAdminManagementTest.php](../../tests/Feature/Admin/SuperAdminManagementTest.php) | Modificado | Comprueba ausencia del formulario y rechazo del servidor para docentes no elegibles, retorno al listado filtrado, motivo y registro de la suspensión de cuenta, y efectos independientes del impago. |
| [TeacherSubscriptionCheckoutTest.php](../../tests/Feature/TeacherSubscriptionCheckoutTest.php) | Modificado | Comprueba que un paquete pendiente deja abierta la elección. Prueba el rechazo de folios ausentes, inexistentes o de otro paquete y la activación con un folio válido. |
| [TeacherVerificationFlowTest.php](../../tests/Feature/Auth/TeacherVerificationFlowTest.php) | Modificado | Comprueba que el correo de aprobación indica cómo iniciar la prueba o contratar y que el docente recién aprobado llega a la selección de plan. |
| [ManipulatedFormInputTest.php](../../tests/Feature/ManipulatedFormInputTest.php) | Modificado | Envía una asignación pendiente con datos válidos a una cuenta estudiantil y verifica que Laravel conserva la respuesta institucional `400`. |

## Documentos de referencia

| Documento | Criterio aplicado | Edición durante la corrección |
| --- | --- | --- |
| `Manual de Programación Web (MPW-V3).pdf` | §2.8 y §8.10.1 para las etapas de acreditación, selección y operación. §5.1.4 para los controles de Laravel y Blade. §7.8 para textos de acciones claros. §8.10.6, p. 114, para el registro en dos pasos y la acreditación por código o comprobante privado PDF/JPG/PNG de hasta 5 MB. §8.11, Tabla 18, para los mensajes en español. §1.3.4 para los tres servicios de Sail. | Consulta |
| `Manual de Calidad (MC-V3).pdf` | §5.3 para identificar el documento autorizado vigente durante el análisis. | Consulta |
| `Lista_maestra_requerimientos.xlsx` | RF-AUT-001 para el alta docente, RF-ADM-002 para la consulta administrativa de estudiantes, RNF-SEG-007 para controles de archivos en el servidor y RNF-CON-003 para prevención de duplicados. RF-SUS-004 y RF-SUS-005 para confirmación de pago y renovación. RF-ADM-001 y RF-ADM-003 a RF-ADM-007 para consultas, cuenta y evidencia de pago. RF-ADM-017 y RF-ADM-018 para bitácora y confirmación. | Consulta |
| [ADR-057](../adrs/ADR-057_Verificacion_Identidad_Docente_Hibrida_y_Purga_LFPDPPP.md) | Detalla acreditación híbrida, controles de acceso y purga. Describe la inspección local, los límites, el despliegue y el ajuste de hilos del analizador. | Actualizado |
| [ADR-058](../adrs/ADR-058_Pasarela_Pago_Simulada_Onboarding_Docente_y_Transacciones.md) y [ADR-060](../adrs/ADR-060_Overlay_Bloqueante_Seleccion_Planes_Dashboard_y_Normalizacion_Cuotas.md) | Detallan la selección de plan posterior y el cierre de esa etapa mediante una asignación administrativa con pago confirmado. | Consulta |

## Verificación del alta, la acreditación y la intervención administrativa

- La suite completa de la implementación pasó en Sail con PostgreSQL `testing` con **675 pruebas y 5,001 aserciones**. Se comprobó también la confirmación y cancelación de formularios con los manejadores JavaScript.
- El bloqueo se aplica a las nuevas operaciones. Este cambio no incluyó migraciones ni regularización de suscripciones históricas, y la evidencia de la suite corresponde a la revisión de código de esa intervención.
- La revisión de correo, registro, invitación y envíos duplicados pasó **49 pruebas y 746 aserciones**. En navegador, con una respuesta demorada y pantalla móvil de 320 px, doble clic y Enter produjeron un solo envío en registro documental, registro por código y reenvío. Se comprobaron el cambio de mensaje a los ocho segundos y la recuperación del botón al volver atrás.
- Tras activar las cuatro CPU se volvieron a ejecutar **29 pruebas de Laravel y 604 aserciones** de acreditación, reenvío e invitaciones, además de **6 pruebas del analizador**. Se verificó que ONNX toma el valor configurado usando tres hilos en una copia temporal y que cero se rechaza al iniciar.
- Con el servicio activo y sin sustituir los filtros, el horario de prueba generó una vista previa, un PDF con desnudez artística en la segunda página fue bloqueado por el filtro visual y otro PDF con la muestra inofensiva EICAR fue bloqueado por ClamAV. Ambos rechazos impidieron la vista previa. Las pruebas del servicio y las mediciones usaron documentos de prueba, sin cuentas ni archivos de docentes.

## Auditoría y pruebas visibles

El 6 de diciembre se preparó el escenario local con un superadministrador, cinco docentes, 200 alumnos, cinco grupos, 400 matrículas, 1.010 reactivos y 19 exámenes iniciales. La auditoría combinó consultas y pruebas de servicios con una segunda ejecución de las pantallas en Chromium visible. Se identificaron 15 hallazgos distintos, uno alto, seis medios y ocho bajos. El 7 de diciembre se abordaron los 15 empezando por grupos y calificaciones. Trece se comprobaron en la superficie afectada. En los dos de la tarjeta Flutter se corrigió Dart y se verificó la API local con PostgreSQL. [Escenario inicial](/tmp/acs-qa/evidencia/escenario.md) · [Informe QA V3 y matriz por hallazgo](</home/laambws/Descargas/manuales/acode-solutions/09_Nuevos_Requerimientos/Informe_QA_V3.md>)

| Etapa | Método y resultado |
| --- | --- |
| Diagnóstico inicial y fase 2.5, 6 de diciembre | En las áreas A, B, C y E se ejercitaron formularios y recorridos por rol en Chromium de escritorio y con emulación móvil. Se registraron 34 sesiones, 35 videos y 230 pares de capturas. Las consultas de la BD permitieron distinguir el bloqueo del navegador, el rechazo del servidor y el cambio persistido. [Índice por sesión y formulario](/tmp/acs-qa/evidencia/visible-v2/indice-evidencia.json) |
| Reglas de negocio, contrato e integridad | Se cotejaron las respuestas de la API con el cliente Dart y las filas de cada intento. Se revisaron claves foráneas, duplicados y calificaciones. En la cola de ensayo, un fallo transitorio de la evaluación IA seguido de un reintento dejó una evaluación y cero créditos cobrados para la respuesta de prueba. [Cola local](/tmp/acs-qa/evidencia/visible-v2/C-job.jsonl) · [Integridad de PostgreSQL](/tmp/acs-qa/evidencia/visible-v2/G-integridad.json) |
| Carga local del área D | Cuatro olas por HTTP con 10, 50, 100 y 200 alumnos produjeron 360 entregas y 1.080 operaciones correctas. El percentil 95 de entrega fue, respectivamente, 1,619 s, 3,474 s, 7,797 s y 12,036 s. Son mediciones de una ola por nivel en localhost. [Medición con 200 alumnos](/tmp/acs-qa/evidencia/visible-v2/carga-loopback-200.json) |
| Correcciones académicas, de acceso y de presentación, 7 de diciembre | Se grabaron 17 sesiones, dos con emulación móvil, 17 videos, 17 trazas y 244 capturas, incluidos 116 pares de antes y después. En PostgreSQL aislado pasaron las selecciones de campus, banco, recuperación y formularios, con 112, 29, 33 y 187 pruebas respectivamente. [Índice de las correcciones](/tmp/acs-qa/evidencia/correcciones-20261207/indice-evidencia.json) · [Regresión de campus](/tmp/acs-qa/evidencia/correcciones-20261207/regresiones-campus.txt) |
| Pagos y planes, 7 de diciembre | Se verificaron por separado selección de plan, cupos, cobros, reintentos y reducción. El informe enlaza cada sesión con su traza, video y comprobaciones en la base de ensayo. [Verificación de pagos y planes](/tmp/acs-qa/evidencia/planes-20261207/verificacion.md) |

Para la fase 2.5 se usó Playwright instalado en `/tmp/acs-qa/browser/`, con ventana visible de 1366 × 768, `headless=false`, pausa de 400 ms entre acciones y escritura secuencial de 50 ms por carácter. Se abrieron hasta tres ventanas simultáneas. Cada sesión registró consola y peticiones fallidas, y cada envío dejó capturas antes y después. Las trazas se consultan con `playwright show-trace`. La sesión móvil de esta fase emuló un Pixel 7. [Método y cobertura por área](</home/laambws/Descargas/manuales/acode-solutions/09_Nuevos_Requerimientos/Informe_QA_V3.md>)

## Grupos, matrículas y calificaciones

**G-01 · Alta y edición de grupos.** La auditoría del 6 de diciembre de 2026 detectó que el alta de grupos terminaba en HTTP 500 en la base de desarrollo. El 7 de diciembre se ensayó la migración BD01-2026-047 sobre una copia restaurada y se aplicó en desarrollo. Incorporó la clave de creación por docente y la versión de edición. Los 24 grupos existentes partieron de versión 0. En Chromium, el docente QA 77 dio doble clic al guardar, se creó el grupo 25 una sola vez y, después de editar y recargar, recuperó su descripción y la versión 1. Una edición sobre una versión anterior exige revisar los cambios antes de volver a guardar. La migración añadió `creation_key`, la restricción única por docente y clave, y `edit_version` con valor inicial cero. [Migración de grupos](../../database/migrations/2026_11_28_000001_bd01_2026_047_add_form_concurrency_to_acs_groups.php) [Auditoría visible inicial](/tmp/acs-qa/evidencia/visible-v2/academico.md) · [Grupo 25 en PostgreSQL](/tmp/acs-qa/evidencia/correcciones-20261207/G01-grupos.json)

| Operación | Rutas web |
|---|---|
| Crear y editar un grupo | `GET /groups/create`, `POST /groups`, `GET /groups/{group}/edit`, `PUT` o `PATCH /groups/{group}` |
| Gestionar matrícula y estado | Alumno en `GET` y `POST /grupos/unirse`. Docente en `POST /groups/{group}/cerrar` y `POST /groups/{group}/reabrir` |
| Abrir y guardar la sábana | `GET /docente/calificaciones` y `GET` o `POST /groups/{group}/periodos/{period}/sabana` |
| Exportar la sábana del periodo a Excel | `GET /groups/{group}/periodos/{period}/sabana/export` |
| Revisar una entrega | `GET` y `POST /exams/{exam}/revision/{attempt}` |

El alumno 261 se inscribió en el grupo 24. Repetir la inscripción, cerrar el grupo y reabrirlo conservaron una matrícula. En el periodo 7 se guardaron 64,75, 0 y 100. El sistema detuvo la conversión a escala entera mientras había una nota fraccionaria.

**A-05 · Signo de las calificaciones manuales.** En la verificación posterior, el docente 75 tecleó y pegó −5 en la sábana del grupo 26, periodo 8. En ambos casos vio el mensaje de mínimo, el navegador bloqueó el envío y la fila 4 de `acs_student_period_grades` conservó 100 tras recargar. El control numérico conserva el signo al teclear o pegar para que la validación detecte el valor negativo. [Control numérico](../../public/js/academic-number.js) [Matrícula](/tmp/acs-qa/evidencia/visible-v2/matricula-261.json) · [Cambio de escala](/tmp/acs-qa/evidencia/visible-v2/sabana-24.json) · [Registro del campo y de la nota](/tmp/acs-qa/evidencia/correcciones-20261207/calificaciones-y-plazos-verificados.json)

**B-01 · Calificación definitiva.** Para ponderaciones publicables, la nota definitiva es la fracción de puntos obtenidos sobre el peso total real, multiplicada por el máximo de la escala y redondeada a dos decimales. Publicación y configuración comparten la tolerancia de 0,01 sobre 100. Los pesos históricos que quedan fuera conservan su conversión anterior. [Decisión de escalas](../adrs/ADR-056_Rediseno_Flujo_Examenes_Asignacion_Dual_y_Escalas.md) · [Regla de publicación](../../app/Models/Exam.php) Se probaron ponderaciones de 99,99, 100 y 100,01 en las escalas de 0 a 10 y de 0 a 100. El intento 1484 obtuvo 5,01 por 50,05 puntos brutos sobre 100. En la revisión del intento mixto 1478, el docente otorgó 50,01 puntos a la respuesta abierta, el total bruto quedó en 100,01 y la nota final en 100,00. Los intentos históricos 19, 543 y 1465 conservaron su calificación previa de 100,01. [Cálculo](../../app/Services/GradeCalculatorService.php) · [Seis combinaciones y revisión docente](/tmp/acs-qa/evidencia/correcciones-20261207/calificaciones-y-plazos-verificados.json) · [13 pruebas de cálculo](/tmp/acs-qa/evidencia/correcciones-20261207/B-01-phpunit.txt)

## Publicación y entrega de exámenes

El docente arma el examen en `GET /exams/{exam}/armar`, genera y revisa la propuesta, y publica en `POST /exams/{exam}/publicar`. En el borrador 42 descartó el primer sorteo y aceptó dos reactivos del siguiente. En `GET /mis-examenes`, el alumno 256 vio el programado 21 y el cerrado 23 sin enlace de inicio. El borrador 20 quedó fuera de su listado. El docente autorizó una nueva oportunidad en `POST /exams/{exam}/revision/{attempt}/reaplicacion` para el examen 41. El alumno 275 entregó el segundo intento 1471 y el primero 1465 conservó su calificación. [Sorteo](/tmp/acs-qa/evidencia/visible-v2/sorteo.json) · [Disponibilidad visible](/tmp/acs-qa/evidencia/visible-v2/ventanas-alumno.json) · [Reaplicación en Chromium](/tmp/acs-qa/evidencia/visible-v2/reaplicacion-ui.json)

En el intento 1465, el alumno 275 recuperó la selección del reactivo 88 después de recargar, volvió al mismo reactivo con Atrás y lo abrió en una segunda pestaña. El doble clic en el envío final llevó al resultado del mismo intento. Mientras el alumno respondía, la pantalla docente del examen 41 mostraba el título deshabilitado y ocultaba la acción Guardar. [Recorrido del alumno y del docente](/tmp/acs-qa/evidencia/visible-v2/alumno-docente.json) · [Bitácora del doble clic](/tmp/acs-qa/evidencia/visible-v2/alumno-integral-mxck5jl3.jsonl)

Las rutas docentes del armado incluyen `POST /exams/{exam}/propuesta`, `POST /exams/{exam}/propuesta/descartar` y `POST /exams/{exam}/propuesta/aceptar`. El horario y las ponderaciones se consultan y actualizan en `GET /exams/{exam}/configuracion` y `PUT /exams/{exam}/configuracion`. El cierre anticipado se solicita en `POST /exams/{exam}/cerrar`. [Rutas web](../../routes/web.php) · [Armado, publicación y configuración](../../app/Services/ExamAssemblyService.php)

**B-02 · Cierre de admisión en modalidad secuencial.** La regla RF-EXA-050 fija hasta cuándo la ventana publicada admite un nuevo intento. Un alumno que ya entró puede contestar dentro de su tiempo individual. El examen 51 cerraba la admisión a las 00:46:11. El alumno 275 inició a las 00:45:45 y entregó a las 00:47:24. Habían transcurrido 99 de los 300 segundos del reactivo. PostgreSQL registró el intento 1487 como entregado con una respuesta y 100/100. [Registro de tiempos](/tmp/acs-qa/evidencia/correcciones-20261207/plazo-fix-plazo-mxcwoqcc.json) · [Traza visible](/tmp/acs-qa/evidencia/correcciones-20261207/trazas/fix-plazo-mxcwoqcc.zip)

**Navegación libre.** Al agotar el tiempo individual, termina la edición y se entrega inmediatamente lo que se haya guardado. En el examen 52, el intento 1489 empezó a las 00:48:05 y guardó la respuesta 2975 a las 00:48:07. A las 00:49:05 coincidieron `free_edit_until`, `free_close_at` y `submitted_at`. Tras recargar había una sola entrega, una respuesta y 100/100. El navegador registró un envío automático y una respuesta 409 de presencia tras el cierre. La selección comercial de paquetes sigue pendiente. La lista `free_navigation_tiers` está vacía por defecto. La prueba habilitó la modalidad en su entorno local. [Configuración](../../config/exams.php) · [Estado antes, al vencer y al recargar](/tmp/acs-qa/evidencia/correcciones-20261207/libre-fix-libre-mxcwrylr.json) · [Traza del minuto completo](/tmp/acs-qa/evidencia/correcciones-20261207/trazas/fix-libre-mxcwrylr.zip)

| Paso del alumno | Ruta web |
|---|---|
| Leer instrucciones e iniciar | `GET /examenes/{exam}/instrucciones`, `POST /examenes/{exam}/iniciar` |
| Consultar presencia de la sesión | `POST /intentos/{attempt}/presencia` |
| Presentar, autoguardar y confirmar respuesta secuencial | `GET /intentos/{attempt}`, `POST /intentos/{attempt}/borrador`, `POST /intentos/{attempt}/responder` |
| Entregar y consultar el resultado | `POST /intentos/{attempt}/terminar`, `GET /intentos/{attempt}/resultado` |

La configuración fija en cero segundos la gracia predeterminada de navegación libre. El cierre de los intentos pendientes se revisa cada minuto y una solicitud también puede finalizar un intento cuyo plazo ya venció. Se comprueban los tiempos guardados para ese intento. [Configuración](../../config/exams.php) · [Tareas de Laravel](../../routes/console.php) · [Pruebas de navegación libre](../../tests/Feature/Exam/FreeNavigationTest.php)

## Contrato móvil y monitor docente

**F-01 y F-02 · Reaplicación y canal de presentación.** El listado `GET /api/v1/exams` comunica `attempt_status`, `attempts_allowed`, `attempts_used` y `web_only`. El cliente Dart toma en cuenta los intentos autorizados y los consumidos para ofrecer la reaplicación. El examen libre 27 anunció `web_only: true`. La API local devolvió 409 con «Abre el examen en la web para utilizar la navegación libre» y conservó cero intentos de ese alumno. En el examen 50, la autorización dejó dos intentos permitidos y uno usado. El segundo se pudo iniciar y entregar. PostgreSQL conservó los intentos 1483 y 1485 con cinco respuestas cada uno. Se actualizaron el modelo, los textos y la tarjeta del alumno. La ejecución de las pruebas de modelo y widget y la comprobación en una pantalla Flutter quedaron pendientes por decisión del responsable. [Listado y modalidad libre](/tmp/acs-qa/evidencia/correcciones-20261207/F-H04-contrato.json) · [Segundo intento en PostgreSQL](/tmp/acs-qa/evidencia/correcciones-20261207/F01-reaplicacion.json)

**H-04 · Ejemplo de respuesta de la API.** El alumno inicia en `POST /api/v1/exams/take` y contesta en `POST /api/v1/exams/{exam}/answers`. En los cinco ejemplos HTTP 200 documentados, la envoltura usa `status`, `code`, `message`, `data` y `errors`. En `data` se reciben `question`, `remaining_seconds` y `late_answer`. La pregunta usa `question_type` y `statement`. Las cuatro modalidades observadas fueron opción múltiple, relación, abierta y código. Al terminar, `question` y `remaining_seconds` llegan a `null`. [Ejemplos por tipo y cierre](/tmp/acs-qa/evidencia/correcciones-20261207/manual/ejemplos-respuestas.json)

**H-02 · Monitor en vivo.** El docente abre `GET /exams/{exam}/monitoreo`. En Chromium, el monitor se suscribió a `private-exam.50` y recibió `exam.attempt.started` y `exam.attempt.submitted`. El contador de entregas pasó de 2 a 3 sin recargar. PostgreSQL registró el intento 1490 del alumno 82 como entregado con cinco respuestas. [Canal, eventos, conteos y BD](/tmp/acs-qa/evidencia/correcciones-20261207/H02-H03-monitor-en-vivo.json) · [Pantalla del monitor después de la entrega](/tmp/acs-qa/evidencia/correcciones-20261207/capturas/H02-monitor-H03-captura-mxcwsqfm_H-02-monitor-despues.png)

**H-03 · Radio de los campos.** La fe de erratas del MPW-V3 recoge el radio observado de 8 px en nueve controles visibles. También precisa los nombres del canal y de los eventos del monitor y la ilustración de la respuesta de la API. El PDF de erratas acompaña al manual oficial. [Fe de erratas del MPW-V3](</home/laambws/Descargas/manuales/acode-solutions/08_Manuales_Oficiales_V3/Fe de erratas MPW-V3 - 2026-12-07.pdf>) · [Comprobación en pantalla](/tmp/acs-qa/evidencia/correcciones-20261207/H02-H03-pantallas.json)

En el proyecto móvil, la vista consume los datos del modelo para ofrecer **Iniciar examen** al alumno con una nueva oportunidad autorizada o indicar que se debe abrir el examen en la web. [Modelo Dart](../../../acs-exam-mobile/lib/features/exams/data/models/exam_model.dart) · [Tarjeta del alumno](../../../acs-exam-mobile/lib/features/exams/presentation/widgets/student_exam_card_widget.dart) · [Textos](../../../acs-exam-mobile/lib/core/constants/acs_strings.dart) · [Pruebas del modelo](../../../acs-exam-mobile/test/features/exams/data/models/exam_model_test.dart) · [Pruebas del listado](../../../acs-exam-mobile/test/features/exams/presentation/widgets/exams_list_body_widget_test.dart)

## Banco de reactivos y recuperación de cuenta

### Banco de reactivos

**A-01. Límite del código inicial.** El formulario de edición y la importación aplicaban límites distintos. Ahora el banco admite hasta 10 000 caracteres de código inicial tanto en un ejercicio ordinario como en uno de «encontrar el error». CSV y XLSX aceptaron muestras de 10 000 caracteres y rechazaron las de 10 001 en la vista previa. La vista previa indicó la fila y deshabilitó el guardado del archivo inválido. Al confirmar los dos archivos válidos se crearon los reactivos QA 1055–1058. PostgreSQL confirmó la longitud, la sangría, los caracteres acentuados, los saltos de línea y la modalidad de cada uno. Los históricos 1050 y 1051 conservaron sus 10 001 caracteres. La edición válida se comprobó de nuevo tras ajustar el guion a la redirección al detalle. [Resultados de interfaz y BD](/tmp/acs-qa/evidencia/correcciones-20261207/A-01-A-03-banco.json) · [Captura del rechazo XLSX](/tmp/acs-qa/evidencia/correcciones-20261207/capturas/A01-A03-banco-mxcwp9mf_A01-A03-xlsx-10001_5_despues.png)

**A-02. Reglas comunes para guardar.** El servicio interno admitía algunos reactivos que el formulario rechazaba. El alta, el lote, la edición, la copia y la importación aplican ahora las mismas reglas de contenido por tipo. Siete casos de componente comprobaron el rechazo de un índice de respuesta inexistente, opciones repetidas, un lote con un enunciado excesivo, una edición de código, una copia histórica y dos archivos inválidos. PostgreSQL conservó los conteos de preguntas, variantes y materias. En Chromium, copiar el histórico 1050 mostró el error y mantuvo el banco del docente en diez preguntas. [Siete cotejos del servicio](/tmp/acs-qa/evidencia/correcciones-20261207/A-02-componente-bd.json) · [Copia desde el navegador y BD](/tmp/acs-qa/evidencia/correcciones-20261207/A02-copia-visible-bd.json)

**A-03. Selección de respuesta.** La selección inexistente ya se rechazaba, pero el texto anterior describía el índice interno. La vista previa de ambos formatos mostró «La opción seleccionada en respuesta correcta no es válida», conforme a la plantilla del MPW-V3, §8.11, tabla 18. [Vista previa y errores por fila](/tmp/acs-qa/evidencia/correcciones-20261207/A-01-A-03-banco.json)

| Operación | Método y ruta | Implementación |
|---|---|---|
| Crear y editar un reactivo | `GET /questions/create`, `POST /questions`, `GET /questions/{question}/edit`, `PUT` o `PATCH /questions/{question}`, `GET /questions/{question}` | [Controlador](../../app/Http/Controllers/QuestionController.php), [alta](../../app/Http/Requests/QuestionStoreRequest.php), [edición](../../app/Http/Requests/QuestionUpdateRequest.php) |
| Capturar un lote o duplicar | `GET /questions/batch/create`, `POST /questions/batch`, `POST /questions/{question}/duplicate` | [Validación del lote](../../app/Http/Requests/QuestionBatchStoreRequest.php), [servicio del banco](../../app/Services/QuestionBankService.php) |
| Previsualizar y confirmar CSV o XLSX | `POST /questions/import/preview`, `POST /questions/import` | [Reglas y normalización por tipo](../../app/Support/ValidatesQuestionPayload.php), [adaptador de los formularios](../../app/Http/Requests/Concerns/NormalizesQuestionInputs.php), [servicio de importación](../../app/Services/QuestionBankService.php) |

Las suites de certificación y gestión del banco pasaron 29 pruebas con 430 aserciones. La evidencia de escritorio incluye tres sesiones, cada una con video, traza y capturas antes y después. [Certificación](../../tests/Feature/QuestionBankCertificationTest.php) · [Gestión](../../tests/Feature/QuestionBankManagementTest.php) · [Salida PHPUnit](/tmp/acs-qa/evidencia/correcciones-20261207/A-01-A-03-phpunit.txt) · [Índice de sesiones y capturas](/tmp/acs-qa/evidencia/correcciones-20261207/indice-evidencia.json)

### Cuentas y acceso

**A-04. Recuperación con mayúsculas y minúsculas.** La recuperación fallaba para cuentas históricas cuyo correo se había guardado con una combinación de mayúsculas y minúsculas. El servicio busca una cuenta única sin distinguirlas y vincula el enlace al identificador y al correo persistidos. Si dos cuentas históricas coinciden, la búsqueda se considera ambigua. La solicitud presenta la respuesta neutra. La suite cubre la ambigüedad tanto en recuperación como en inicio de sesión. [Identidad del usuario](../../app/Models/User.php) · [Servicio](../../app/Services/AuthService.php) · [Pruebas de recuperación](../../tests/Feature/PasswordResetTest.php)

Las altas nuevas guardan el correo recortado y en minúsculas. El alta por consola también comprueba si ya existe una cuenta equivalente. El ingreso y la confirmación o el reenvío del segundo factor de la API emplean la identidad única y los roles admitidos por el cliente móvil. [Alta del superadministrador](../../app/Console/Commands/CreateSuperAdminCommand.php) · [Autenticación de la API](../../app/Http/Controllers/Api/V1/AuthController.php)

La migración oficial BD01-2026-046 creó en desarrollo `acs_password_reset_tokens` con el correo como clave primaria, el token y su fecha de creación. [Migración de recuperación](../../database/migrations/2026_12_01_000001_bd01_2026_046_create_acs_password_reset_tokens_table.php)

En dos sesiones visibles se pidió un enlace para la misma cuenta QA 282 con distinta capitalización. El enlace del correo local abrió el formulario con la dirección del titular. Cada solicitud pasó de cero a una fila de recuperación y cada canje volvió a cero. En ambas sesiones se accedió al panel después del segundo factor. Se restituyó la contraseña original, se conservó la grafía del correo y la cuenta terminó con cero tokens de recuperación y cero tokens API. En PostgreSQL aislado pasaron 33 pruebas de recuperación, segundo factor y alta por consola, con 135 aserciones. [Secuencia de ocho cotejos en BD](/tmp/acs-qa/evidencia/correcciones-20261207/A-04-recuperacion.json) · [Salida PHPUnit](/tmp/acs-qa/evidencia/correcciones-20261207/A-04-phpunit.txt) · [Videos y trazas](/tmp/acs-qa/evidencia/correcciones-20261207/A04-H05-H06-evidencia.json)

| Operación | Método y ruta | Implementación |
|---|---|---|
| Solicitar el enlace | `GET /olvide-contrasena`, `POST /olvide-contrasena` | [Controlador de recuperación](../../app/Http/Controllers/Auth/PasswordResetController.php), [formulario](../../resources/views/auth/forgot-password.blade.php) |
| Cambiar la contraseña con enlace | `GET /restablecer-contrasena/{token}`, `POST /restablecer-contrasena` | [Controlador de recuperación](../../app/Http/Controllers/Auth/PasswordResetController.php), [servicio](../../app/Services/AuthService.php) |
| Entrar y confirmar el segundo factor en la web | `GET /login`, `POST /login`, `GET /verificar-codigo/{user}`, `POST /verificar-codigo`, `POST /verificar-codigo/reenviar`, `GET /dashboard` | [Controlador de acceso](../../app/Http/Controllers/Auth/LoginController.php), [rutas web](../../routes/web.php) |
| Acceso y segundo factor en la API | `POST /api/v1/auth/login`, `POST /api/v1/auth/two-factor`, `POST /api/v1/auth/two-factor/resend`, `POST /api/v1/auth/logout` | [Controlador de API](../../app/Http/Controllers/Api/V1/AuthController.php), [rutas API](../../routes/api.php), [pruebas de reenvío](../../tests/Feature/Api/TwoFactorResendTest.php) |

**Cobertura de acceso previa a pagos.** La auditoría visible documentó el acceso con segundo factor de administrador, docente y alumno. El docente 78 recibió los errores previstos en el perfil, cambió la contraseña y recuperó la original. Un alumno reanudó su borrador después de caducar la sesión web y volver a autenticarse. Por API se registraron los rechazos posteriores al cierre de sesión y al vencimiento del token. Se comprobó también que el docente viera como texto las etiquetas incluidas en una respuesta de alumno y que el catálogo de otro docente omitiera el examen ajeno. La comprobación directa de autorización entre propietarios y la matriz de permisos de todas las rutas quedaron pendientes en esa auditoría. La prueba pública de registro llegó a las validaciones y al paso documental. El dominio reservado de QA y la restricción a localhost limitaron el alta completa por ese recorrido. [Recorrido visible por rol](/tmp/acs-qa/evidencia/visible-v2/informe-validar.md) · [Perfil y credenciales](/tmp/acs-qa/evidencia/visible-v2/docente-78-credenciales.json) · [Revocación API](/tmp/acs-qa/evidencia/visible-v2/E-revocacion.json) · [Vencimiento API](/tmp/acs-qa/evidencia/visible-v2/C-sesion.json) · [Registro público y alcance](/tmp/acs-qa/evidencia/visible-v2/apoyo-admin.md)

### Mensajes y estilo de los formularios

**H-05. Archivos del banco.** Ante un PDF o una imagen inválidos, Laravel devolvía el motivo pero el borde seguía gris y la alerta tenía un rojo distinto del previsto. Las pruebas visibles confirmaron el rechazo de ambos adjuntos y comprobaron borde y mensaje en `#DC2626`, con `aria-invalid="true"` en el control correspondiente. Tras retirar los archivos, el alta correcta guardó la pregunta 1059, con cinco segundos y ambas rutas de adjunto nulas. [Componente de campo](../../resources/views/components/form/group.blade.php) · [Controles de archivo](../../resources/views/questions/_partials/form-fields.blade.php) · [Estilo, respuesta y datos](/tmp/acs-qa/evidencia/correcciones-20261207/H05-H06-1796625994221.json) · [Captura del rechazo](/tmp/acs-qa/evidencia/correcciones-20261207/capturas/H05-H06-banco-en-US-mxcwqlbt_H05-ADJUNTOS-INVALIDOS_4_despues.png)

**H-06. Validación en español.** En recuperación y en el banco, varias restricciones HTML5 mostraban el mensaje del idioma de Chromium. Los formularios señalados ahora muestran el mensaje junto al campo, lo asocian mediante `aria-describedby` y retiran el error al corregirlo. Con Chromium configurado en inglés, el correo vacío o mal formado, el título de lote vacío y un tiempo inferior a cinco segundos produjeron mensajes en español. Estos casos quedaron bloqueados antes del POST. La corrección permitió guardar el lote con la pregunta 1060 a cinco segundos. [Validación en el navegador](../../public/js/form-validation.js) · [Alta](../../resources/views/questions/create.blade.php) · [Edición](../../resources/views/questions/edit.blade.php) · [Lote](../../resources/views/questions/batch-create.blade.php) · [Comprobación web y BD](/tmp/acs-qa/evidencia/correcciones-20261207/H05-H06-1796625994221.json)

**Web móvil.** Con emulación móvil de Chromium y el navegador en inglés se repitieron la recuperación y la edición de un reactivo. El correo válido permitió enviar la solicitud. En edición, el valor inválido conservó los cinco segundos de la fila. Al corregir el campo a 30 desapareció el error y el control quedó válido. Ese paso terminó antes de guardar, por lo que PostgreSQL siguió mostrando cinco segundos. Las sesiones documentan la web con emulación móvil. La suite adicional de formularios y registro pasó 187 pruebas con 416 aserciones. [Cotejo móvil y BD](/tmp/acs-qa/evidencia/correcciones-20261207/H06-final.json) · [Captura móvil](/tmp/acs-qa/evidencia/correcciones-20261207/capturas/H06-final-movil-en-US-mxcwsyyp_H06-TIEMPO-EDITAR_6_despues.png) · [Traza móvil](/tmp/acs-qa/evidencia/correcciones-20261207/trazas/H06-final-movil-en-US-mxcwsyyp.zip) · [Salida PHPUnit](/tmp/acs-qa/evidencia/correcciones-20261207/regresiones-formularios.txt)

## Pagos y planes docentes

El 7 de diciembre de 2026 se verificaron en desarrollo local la ocupación por grupo, la sustitución de tarjeta y la reducción al finalizar el periodo pagado. La pasarela utilizada fue la simulada de ACS-Exam. DE-06 documenta el ajuste de RF-SUS-001, 003, 005, 006, 007, 011 y 014 y la incorporación de RF-SUS-016 para la reducción programada. [DE-06 · Pagos y planes docentes](<../../../../Descargas/manuales/acode-solutions/09_Nuevos_Requerimientos/DE-06 Pagos y planes docentes.docx>) · [Lista maestra de requerimientos](../../../../Descargas/manuales/acode-solutions/09_Nuevos_Requerimientos/Lista_maestra_requerimientos.xlsx) · [ADR-071](../adrs/ADR-071_Cupos_y_reduccion_de_planes_docentes.md)

### Rutas de suscripciones

Las once rutas docentes exigen sesión, cuenta activa y docente acreditado. El parámetro `{package}` es el identificador numérico del paquete. Cinco operaciones son nuevas en esta intervención, la consulta y sustitución de tarjeta y la revisión, programación y cancelación de una reducción. El catálogo público en `GET /` y la selección inicial en `GET /dashboard` también muestran las capacidades del plan. [Planes en la portada](../../resources/views/landing/plans.blade.php) · [Capacidades de cada paquete](../../resources/views/components/subscription/package-capabilities.blade.php) [Definición de rutas](../../routes/web.php) · [Controlador de suscripción](../../app/Http/Controllers/TeacherSubscriptionController.php) · [Controlador de tarjeta](../../app/Http/Controllers/RenewalCardController.php) · [Controlador de reducción](../../app/Http/Controllers/SubscriptionPlanChangeController.php)

| Método | Ruta | Nombre Laravel | Función |
|---|---|---|---|
| GET | `/docente/suscripcion` | `teacher.subscription.index` | Plan, vigencia, domiciliación, cupos e historial de pagos. |
| POST | `/docente/suscripcion/prueba-gratuita` | `teacher.subscription.free-trial` | Completar la selección inicial con la prueba gratuita. |
| GET | `/docente/suscripcion/checkout/{package}` | `teacher.subscription.checkout` | Mostrar el paquete y su compatibilidad para contratar. |
| POST | `/docente/suscripcion/checkout/{package}` | `teacher.subscription.pay` | Validar cuotas y procesar un pago por tarjeta o SPEI. |
| GET | `/docente/suscripcion/tarjeta` | `teacher.subscription.card.edit` | Mostrar el formulario de autorización o sustitución. |
| PUT | `/docente/suscripcion/tarjeta` | `teacher.subscription.card.update` | Guardar la tarjeta aprobada con consentimiento del titular. |
| POST | `/docente/suscripcion/actualizar/{package}` | `teacher.subscription.upgrade` | Subir de nivel con una domiciliación vigente. |
| GET | `/docente/suscripcion/reducir/{package}` | `teacher.subscription.change` | Simular la reducción e identificar ajustes concretos. |
| POST | `/docente/suscripcion/reducir/{package}` | `teacher.subscription.schedule-change` | Confirmar destino, tarifa y fecha de corte. |
| DELETE | `/docente/suscripcion/reducir/{package}` | `teacher.subscription.cancel-change` | Retirar la reducción y conservar las condiciones del plan actual. |
| POST | `/docente/suscripcion/cancelar-renovacion` | `teacher.subscription.cancel-renewal` | Desactivar la domiciliación y cancelar la reducción pendiente. |

Las acciones de asignación, consulta de folios y suspensión por impago del superadministrador se detallan en [Rutas operativas](#rutas-operativas).

### Qué puede hacer el docente

1. **Contratar o recontratar.** El pago aprobado activa un mes y genera un folio en MXN. La selección inicial y el pago desde el panel vuelven al dashboard. Las demás contrataciones regresan a «Mi suscripción». Un rechazo de la pasarela queda en el historial y conserva el plan anterior. La contratación verifica de nuevo el uso bajo bloqueo antes de enviar el cargo a la pasarela. Si hay excedentes, muestra los recursos que requieren ajuste. [Contratación y transacciones](../../app/Services/TeacherSubscriptionService.php) · [Formulario de contratación](../../resources/views/teacher/subscription/checkout.blade.php)
2. **Autorizar o sustituir la tarjeta y cancelar la renovación.** SPEI cubre un periodo y admite una autorización posterior por separado. La nueva tarjeta requiere consentimiento expreso y aprobación. El éxito conserva la vigencia, el precio confirmado y la reducción pendiente, incluso durante los reintentos. Un rechazo conserva la autorización anterior. La sustitución se registra en auditoría y no genera transacción de pago. La cancelación permite usar el resto del periodo ya pagado. [Formulario de tarjeta](../../resources/views/teacher/subscription/renewal-card.blade.php) · [Contrato de la pasarela](../../app/Contracts/PaymentGatewayContract.php)
3. **Subir de nivel.** Con una tarjeta domiciliada, el plan superior se habilita en el momento. El historial registra un movimiento de importe cero y la nueva tarifa se aplica en la siguiente renovación. Si existe una reducción programada, el docente debe cancelarla antes de subir de nivel. [Servicio de suscripciones](../../app/Services/TeacherSubscriptionService.php)
4. **Reducir al vencimiento.** El simulador muestra paquete, precio, fecha y excedentes. Sus enlaces llevan al grupo, reactivo o examen para que el docente decida qué ajustar. Las sugerencias pueden incluir grupos sin intentos y reactivos fuera de exámenes. Al regresar se recalcula el uso. Solo se programa un destino vigente, de menor precio y compatible. Antes del corte el docente puede elegir expresamente continuar con el plan anterior. [Evaluación de cupos](../../app/Services/SubscriptionLimitService.php) · [Programación y cancelación](../../app/Services/SubscriptionPlanChangeService.php)
5. **Procesar el corte.** El programador ejecuta `subscriptions:renew --scheduled` cada minuto para los primeros cortes programados y `subscriptions:renew` a las 02:00 para renovaciones y reintentos. Al vencer, se cotejan destino, tarifa autorizada y uso. Con tarjeta, el plan inferior se activa después de un único cobro aprobado a su tarifa. Sin autorización recurrente se requiere un pago manual. Si cambia el precio o el uso excede los límites, se detiene el cobro. Un rechazo de tarjeta conserva el plan previo durante la gracia aplicable. Al tercer intento fallido se desactiva la domiciliación y una reducción pendiente pasa a pago manual. [Programador](../../routes/console.php) · [Renovación](../../app/Services/TeacherSubscriptionService.php) · [Cálculo de vigencia](../../app/Models/TeacherSubscription.php)

### Cuotas que se muestran y se comprueban

| Plan | MXN por mes | Grupos | Inscritos por grupo | Reactivos | Exámenes | Créditos de IA |
|---|---:|---:|---:|---:|---:|---:|
| Prueba gratuita | 0 | 1 | 40 | 50 | 1 | 25 |
| Básico | 299 | 3 | 40 | 5.000 | 5 | 200 |
| Avanzado | 599 | 10 | 120 | 10.000 | 25 | 600 |
| Pro | 999 | Ilimitados | 500 | Ilimitados | Ilimitados | Ilimitados |

«Mi suscripción» identifica el grupo más ocupado y permite desplegar **Ver cupo por grupo** para consultar inscritos y lugares disponibles en cada grupo activo. [Detalle de ocupación](../../resources/views/teacher/subscription/group-occupancy.blade.php) · [Medio de pago y siguiente cobro](../../resources/views/teacher/subscription/_renewal-method.blade.php)

La prueba gratuita aplica consumo histórico a grupos, reactivos, exámenes y créditos de IA. El cupo de inscritos se comprueba por grupo. En planes pagados cuentan los grupos activos, los reactivos vigentes y los exámenes publicados cuya admisión continúa abierta o abrirá en el futuro. Un examen publicado sin cierre definido sigue ocupando plaza. En Básico y Avanzado los créditos de IA se computan por ciclo. Pro los ofrece sin límite. El consumo de IA del periodo anterior queda fuera del cálculo de excedentes al reducir. Cada grupo tiene su propio límite de matrículas, por lo que dos grupos de 35 caben en Básico. [Catálogo](../../database/seeders/SubscriptionPackageSeeder.php) · [Cómputo de cuotas](../../app/Services/SubscriptionLimitService.php)

La inscripción web `POST /grupos/unirse` (`student.groups.join`), la móvil `POST /api/v1/groups/join` (`api.v1.groups.join`) y la reapertura `POST /groups/{group}/reabrir` (`groups.reopen`) comparten la comprobación de cupo. Cerrar manualmente un grupo en `POST /groups/{group}/cerrar` (`groups.close`) conserva sus matrículas y activa la política de retención de 12 meses con aviso previo de 30 días. Publicar en `POST /exams/{exam}/publicar` (`exams.publish`) reserva una plaza. Si la admisión cierra a las 10:00 y Ana tiene hasta las 10:20, el docente recupera la plaza a las 10:00. Ana puede entregar hasta las 10:20 y conserva su calificación. [Matrículas](../../app/Services/GroupEnrollmentService.php) · [Retención](../../app/Services/GroupRetentionService.php) · [Rutas móviles](../../routes/api.php) · [Publicación y cierre](../../tests/Feature/Exam/ExamTeacherWorkflowTest.php)

### Datos persistidos y trazabilidad

| Tabla | Qué revisar |
|---|---|
| `acs_subscription_packages` | Nivel, precio mensual, disponibilidad y cuotas que se aplican al calcular la compatibilidad. |
| `acs_teacher_subscriptions` | Paquete actual, `payment_status` (`pending`, `paid`, `overdue`, `suspended`), inicio y vencimiento. `auto_renew`, `cancelled_at` y `renewal_attempts` describen la domiciliación. La vigencia efectiva también depende de la fecha y de la gracia. |
| `acs_teacher_subscriptions` · columnas nuevas | `card_reference` es una referencia opaca cifrada de la pasarela simulada. `scheduled_package_id`, `scheduled_monthly_price` y `plan_change_status` guardan el destino, la tarifa autorizada y la fase. Sus cuatro valores iniciales admiten nulo. |
| `acs_payment_transactions` | Por folio se consultan docente, paquete, suscripción vinculada cuando corresponde, importe, moneda, método (`card`, `spei`, `none`), concepto (`subscription`, `renewal`, `upgrade`) y resultado (`paid`, `failed`, `no_charge`). |
| `acs_teacher_verifications` | `plan_onboarding_completed_at` registra cuándo el docente terminó la selección inicial. |
| `acs_audit_logs` | Las acciones docentes con prefijo `subscription.` incluyen `freemium_selected`, `payment_succeeded`, `payment_failed`, `upgraded`, `renewal_card_authorized`, `renewal_cancelled`, `downgrade_scheduled`, `downgrade_cancelled`, `downgrade_deferred`, `renewed` y `renewal_failed`. Las intervenciones administrativas se registran como `teacher.subscription_assigned` y `teacher.subscription_suspended`. |

La renovación utiliza la referencia de la tarjeta autorizada. El número completo de la tarjeta y su código de seguridad quedan fuera de las tablas de suscripción y pagos.

El cambio pasa a `scheduled` al confirmarlo, a `blocked` ante incompatibilidad o diferencia de tarifa y a `awaiting_payment` si precisa pago manual. Cancelarlo o activar el nuevo periodo limpia los campos de programación. Ante exceso al corte, el docente recibe un aviso para revisar su uso. El historial de pagos y los datos académicos se conservan. Los bloqueos de docente y suscripción serializan el corte con los cambios de uso y de autorización. [Migración de tarjeta](../../database/migrations/2026_12_07_000101_add_renewal_card_reference_to_acs_teacher_subscriptions.php) · [Migración de reducción](../../database/migrations/2026_12_07_000102_add_scheduled_plan_change_to_teacher_subscriptions.php) · [Transacción de pago](../../app/Models/PaymentTransaction.php) · [Reglas de la pasarela simulada](../../app/Services/Payment/SimulatedPaymentGateway.php)

### Resultados verificados el 7 de diciembre

- **Tarjeta y SPEI.** Tras sustituir la tarjeta, la reducción de Avanzado a Básico produjo un solo cargo de 299 MXN. Un rechazo conservó la programación hasta un reintento aprobado a la misma tarifa. En SPEI el destino quedó pendiente hasta el nuevo pago manual. Dos procesos concurrentes que atendieron un mismo corte dejaron un cargo y una auditoría. [Pruebas de contratación](../../tests/Feature/TeacherSubscriptionCheckoutTest.php) · [Pruebas de renovación](../../tests/Feature/SubscriptionRenewalTest.php) · [Resultado de concurrencia local](/tmp/acs-qa/evidencia/planes-20261207/reduccion-concurrencia.json)
- **Cupos e historial.** Con 41 inscritos para 40 plazas, el corte y la recontratación quedaron bloqueados y el titular conservó únicamente su pago inicial de 599 MXN. El intento de reabrir otro grupo de 47 bajo Básico conservó el grupo cerrado y sus 47 matrículas. Dos altas que competían por el último lugar dejaron 40 inscritos. En la prueba de reloj real se liberó la plaza a las 01:38:25 y el alumno entregó a las 01:38:31 con 100/100. [Pruebas de cuotas](../../tests/Feature/SubscriptionLimitServiceTest.php) · [Cotejo de reapertura](/tmp/acs-qa/evidencia/planes-20261207/reapertura-47-bd.json) · [Cotejo de cierre](/tmp/acs-qa/evidencia/planes-20261207/cupo-examen-cupos-docente-mxcyjrtr-bd.json)
- **Alcance de la verificación.** La regresión integrada terminó con 159 pruebas aprobadas y 1.415 aserciones. El archivo de evidencias incluye 14 sesiones de Chromium visible, dos de ellas móviles, 14 videos, 14 trazas y 123 capturas. Se cotejaron las ocho tablas históricas antes y después de las dos migraciones aditivas. El respaldo posterior de la base de ensayo se restauró con las mismas huellas en las 39 tablas y sus 8.875 filas. Para probar el corte mensual se adelantó exclusivamente la fecha de la suscripción QA y se invocó el servicio del programador. Para la liberación de cupo del examen se utilizó reloj real. La primera visita al pago bloqueado descubrió dos errores de inicialización de Alpine. La repetición, tras la corrección, verificó el aviso de 41 de 40, la ausencia de formulario de cobro y la consola sin errores de JavaScript. [Informe de la ejecución local](/tmp/acs-qa/evidencia/planes-20261207/verificacion.md) · [Resultado integrado](/tmp/acs-qa/evidencia/planes-20261207/regresion-integrada.txt)

## Cierre de la verificación

El responsable eligió conservar los datos QA. Los respaldos y los resultados por etapa permiten identificar la base y el momento de cada cotejo.

| Corte | Resultado y evidencia local |
| --- | --- |
| Antes y después de corregir los hallazgos | El respaldo de desarrollo tenía 8.263 filas en 38 tablas. Al terminar se contaron 8.452 filas en 39 tablas y seguían presentes todas las filas del respaldo. Hubo una operación ajena al ensayo tres segundos después del respaldo. Las diferencias de dos cuentas frente a la auditoría inicial ya existían antes de aplicar las migraciones. [Cotejo de la intervención](/tmp/acs-qa/evidencia/correcciones-20261207/conservacion.json) · [Conciliación previa](/tmp/acs-qa/evidencia/correcciones-20261207/conciliacion-previa-grupos.json) · [Respaldo previo](/tmp/acs-qa/backup/correcciones-20261207/acs_exam_web_antes_correcciones.dump) |
| Desarrollo al aplicar las migraciones de pagos | Se verificó la restauración de la copia de 8.452 filas. Se añadieron cuatro columnas a la suscripción y se cotejaron las filas previas de grupos, matrículas, preguntas, exámenes, intentos, respuestas, suscripciones y transacciones. Coincidieron los conteos y las huellas del contenido anterior en las ocho tablas. [Cotejo de desarrollo](/tmp/acs-qa/evidencia/planes-20261207/conservacion-desarrollo.json) · [Respaldo anterior a pagos](/tmp/acs-qa/backup/planes-20261207/acs_exam_web_antes_planes.dump) |
| Base de ensayo de pagos | Los casos de tarjeta, SPEI, exceso y reapertura se conservaron en el respaldo de `acs_qa_planes`. La restauración en otra base reprodujo las huellas de las 39 tablas y sus 8.875 filas. Los dos contenedores temporales del ensayo se cerraron después de esta comprobación. [Verificación de restauración](/tmp/acs-qa/evidencia/planes-20261207/conservacion-ensayo.json) · [Respaldo QA final](/tmp/acs-qa/evidencia/planes-20261207/despues-pruebas.dump) |

La verificación corresponde al entorno local, con pagos simulados y servicios externos sustituidos o desactivados para los ensayos. La ejecución nativa de Flutter y de sus pruebas de widget y modelo quedó pendiente por decisión del responsable. Las rutas al código son relativas a este repositorio o al proyecto móvil contiguo. Las evidencias de navegador y BD enlazan archivos locales de `/tmp/acs-qa/`, cuyo almacenamiento es temporal.
