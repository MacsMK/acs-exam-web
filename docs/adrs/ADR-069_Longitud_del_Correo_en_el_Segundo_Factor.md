# ADR-069 — Longitud del correo en el segundo factor de la API móvil

> **Estado:** Verificado en local, pendiente de integración\
> **Fecha:** 28 de noviembre de 2026

## 1. Contexto

El registro móvil de estudiantes admitía correos con un límite de 255 caracteres. Al verificar el segundo factor, el mismo correo estaba sujeto a un límite de 150. Un estudiante pudo completar el alta con una dirección válida de 151 caracteres y recibió HTTP 422 al enviarla con su código vigente. [Validación del registro](../../app/Http/Requests/RegisterStudentRequest.php)

## 2. Decisión

Se adoptó `max:255` para el campo opcional `email` de `POST /api/v1/auth/two-factor`. Si se envía el correo, el servidor valida su formato, localiza la cuenta y comprueba el código de seis dígitos. El mismo límite de longitud en ambos pasos permite completar el flujo con la dirección usada en el alta. [Validación del segundo factor](../../app/Http/Requests/VerifyTwoFactorRequest.php) · [Controlador de autenticación](../../app/Http/Controllers/Api/V1/AuthController.php)

## 3. Consecuencias y verificación

La regresión del repositorio registra a un estudiante con un correo de 151 caracteres y comprueba que la verificación con ese correo y el código termina con HTTP 200. En la revalidación local, dos cuentas con direcciones de 150 y 151 caracteres recibieron HTTP 201 en el alta y HTTP 200 en la verificación y el cierre de sesión. [Prueba del flujo móvil](../../tests/Feature/Api/TwoFactorSecurityTest.php)
