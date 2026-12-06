# ADR-065 — Validación y persistencia de la foto de perfil del estudiante

> **Estado:** Aceptado
>
> **Fecha:** 28 de noviembre de 2026
>
> **Implementación:** `637810f`
>
> **Requisitos:** `RF-AUT-008`, `RF-AUT-009`
>
> **Relacionados:** [ADR-031 — Registro web](ADR-031_Registro_Web_con_Aviso_de_Privacidad_Versionado_y_Sesion_2FA_Pendiente.md) y [ADR-049 — Avatar por iniciales](ADR-049_Avatares_Vectoriales_y_Privacidad_LFPDPPP.md)

## 1. Contexto

La auditoría reprodujo tres fallos. Una imagen truncada con cabecera reconocible superaba la validación. Si el disco fallaba al registrar al alumno, la cuenta podía quedar creada y el correo ocupado. Si fallaba al reemplazar la foto, el perfil podía apuntar a un archivo que nadie podía abrir. El ADR-049 había pospuesto la foto personalizada. Este registro documenta su manejo cuando el estudiante decide proporcionarla. Las iniciales siguen siendo la imagen predeterminada.

## 2. Decisión

1. El alta web, el alta por API y el reemplazo comparten la regla de legibilidad para JPEG y PNG de hasta **5 MiB**. La foto es opcional al registrarse. La regla decodifica los píxeles y comprueba el marcador de fin de la imagen JPEG principal. Usa GD y recurre a Imagick si la imagen supera 16 millones de píxeles o falta GD. [Regla de validación](../../app/Rules/ReadableProfilePhoto.php) · [Validación del alta](../../app/Http/Requests/RegisterStudentRequest.php) · [Validación del reemplazo](../../app/Http/Requests/UpdateProfilePhotoRequest.php)
2. El servicio de registro guarda la foto dentro de la transacción que crea al usuario y registra la aceptación del aviso. Primero comprueba la escritura y después emite el segundo factor. Si falla el almacenamiento, el error se asocia al campo `photo`. Si falla un paso posterior, la reversión de la transacción solicita borrar el archivo nuevo. [Servicio de registro](../../app/Services/AuthService.php)
3. Para reemplazar la foto, el servicio bloquea la fila del titular, lee la ruta vigente y escribe en una ruta privada nueva con nombre único. Comprueba que la ruta y el número de bytes escritos coincidan con lo esperado antes de actualizar la referencia. Tras confirmar la transacción elimina la foto anterior. Si el disco falla durante la limpieza, registra el incidente. [Servicio de fotos](../../app/Services/ProfilePhotoService.php)

## 3. Consecuencias y verificación

El alumno puede repetir un alta fallida con el mismo correo o volver a intentar el reemplazo conservando su foto anterior. La lectura bajo bloqueo permite que dos actualizaciones sucesivas retiren el archivo que cada una sustituyó. La decodificación tiene un coste de procesamiento y las imágenes que requieren Imagick se rechazan con una indicación para reducir sus dimensiones cuando la extensión falta.

En la auditoría aislada pasaron **14 pruebas con 72 aserciones** de la suite de fotos. En las pruebas HTTP la API devolvió 422 al fallar el disco y 201 al repetir el alta con el mismo correo. También aceptó una imagen de exactamente 5 MiB y rechazó otra con un byte adicional. Las pruebas versionadas cubren el PNG truncado, el JPEG sin marcador final, el fallo del segundo factor después de escribir y el reemplazo desde dos copias del mismo usuario. [Pruebas de foto del estudiante](../../tests/Feature/Auth/StudentProfilePhotoTest.php)
