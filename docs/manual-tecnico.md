# Manual técnico

Versión vigente: incluye los cambios CR-01 a CR-09 del Informe de Control de Cambios de la Municipalidad de San Joaquín. Producción: https://navidad-solidaria-municipal.onrender.com

## Arquitectura

![Infraestructura](evaluacion-final/evidencias/modelo/png/08-infraestructura.png)

| Capa | Tecnología |
| --- | --- |
| Frontend (`frontend/`) | React 19, TypeScript, Vite y Bootstrap 5.3. Lector de códigos con `BarcodeDetector` y, como respaldo, `zxing-wasm` servido por la propia aplicación. |
| Backend (`backend/`) | Laravel 13 (PHP 8.4), API REST con respuestas JSON. Eloquent es la capa de acceso a datos. |
| Base de datos | PostgreSQL 17; en producción, Supabase. |
| Autenticación | Laravel Sanctum con sesión por cookie HttpOnly y protección CSRF. |
| Autorización | Spatie Laravel Permission: roles y permisos editables desde el panel. |
| Despliegue | Imagen Docker con Apache (`Dockerfile` y `deploy/`) publicada en Render. |

El navegador solo habla con Laravel. React nunca se conecta a PostgreSQL ni contiene credenciales de base de datos.

| Ruta | Contenido |
| --- | --- |
| `backend/app/Http/Controllers/Api` | Controladores de la API. Validan la entrada y comprueban permisos. |
| `backend/app/Http/Middleware` | `EnsureActiveUser` (cuenta activa y generación de sesión) y `EnsurePasswordChanged` (CR-02). |
| `backend/app/Services` | Reglas de negocio: inscripción, validación municipal, inventario, compras, entregas, evidencias, reportes, planificación, rendición y proyección. |
| `backend/app/Support` | Catálogo de permisos (`PermissionCatalog`), eventos de auditoría (`AuditEvents`), documentos (`ChildDocument`) y lectura de cédulas (`IdCardScan`). |
| `backend/database` | 42 migraciones, seeders y factories. |
| `backend/tests` | 197 pruebas PHPUnit (unitarias, funcionales y de concurrencia). |
| `frontend/src` | Vistas por rol, cliente API (`lib/api.ts`), estados de carga (`lib/LoadState.tsx`) y reportes (`reporting/`). |
| `deploy/` | Configuración de Apache y PHP, plantilla `produccion.env.example` y scripts SQL para Supabase. |
| `scripts/test/` | Pruebas PHPUnit sobre un clúster desechable y recorrido E2E en Chrome. |
| `scripts/docs/` | Generación del informe final, el modelo de datos y `Base_de_datos.sql`. |
| `scripts/supabase/` | Arranque y medición de rendimiento contra Supabase. |

## Sesión, roles y permisos

1. La SPA pide `/sanctum/csrf-cookie` y envía las credenciales a `POST /api/login`. Laravel verifica la contraseña y que la cuenta esté activa, regenera la sesión y guarda su generación.
2. `EnsureActiveUser` rechaza la sesión si la cuenta se desactivó o si cambió su `session_generation`. Desactivar una cuenta o restablecer su contraseña cierra sus sesiones.
3. `EnsurePasswordChanged` bloquea todos los endpoints, salvo `/api/me`, `PUT /api/password` y `/api/logout`, mientras `users.must_change_password` sea verdadero (CR-02). La contraseña nueva exige 12 caracteres, mayúsculas, minúsculas, número y símbolo, y debe ser distinta de la anterior.
4. Las rutas se protegen con `can:<permiso>`. Ningún controlador ni servicio autoriza por el nombre del rol (CR-03).
5. Los permisos de alcance `scope.organization` y `scope.delivery_point` limitan los datos de una cuenta a su organización o a su punto de entrega. Al crear una cuenta con esos alcances, la organización o el punto son obligatorios (CR-01).

Roles iniciales: Administrador (protegido), Supervisor, Coordinador, Encargado y Entregador, con 38 permisos. Una cuenta solo puede conceder roles cuyos permisos ella misma posee. La anulación de entregas usa el permiso propio `deliveries.void` y la aprobación de una segunda persona.

## Reglas de negocio

- **Edad:** de 0 a 10 años, calculada a la fecha de inicio de la campaña, con tramos 0–3, 4–7 y 8–10. La edad recomendada de los juguetes es aparte: de 1 a 10 años o vacía.
- **Documento del niño (CR-04):** `children.document_type` admite `rut` (con dígito verificador) o `ipe` (alfanumérico). Se guarda cifrado y se busca por HMAC.
- **Duplicidades (CR-05):** no hay índice único por documento. Una inscripción repetida exige una justificación de al menos 15 caracteres y queda en estado `observed` hasta la decisión municipal. `campaign_effective_awards` impide dos entregas efectivas al mismo niño en una campaña, y un documento que ya recibió regalo bloquea sus otros registros.
- **Inventario:** separa existencias físicas, reservadas y disponibles por juguete y punto. La asignación reserva, la entrega consume y las recepciones de compra suman lo recibido. Las operaciones sobre varias entidades usan transacciones y bloqueos de fila.
- **Entrega:** verificación del apoderado por RUT, de un tercero autorizado o retiro subsidiario por la junta de vecinos (CR-07); firma dibujada, fotografía opcional y comprobante. La lectura de la cédula (CR-06) guarda el formato y el SHA-256 del código como evidencia.
- **Auditoría (CR-08):** `activity_logs` tiene un disparador que impide `UPDATE`, `DELETE` y `TRUNCATE`. Solo el dueño de la tabla puede activar el mantenimiento `nsm.audit_maintenance`. `AuditEvents::CRITICAL` define las operaciones críticas que filtra la pantalla.
- **Proyección (CR-09):** `MunicipalProjection` calcula la tasa real de entrega de campañas anteriores por territorio, tramo de edad y sexo, y aplica el crecimiento y el margen elegidos.

Códigos de respuesta habituales: 401 sin sesión, 403 sin permiso o contraseña por cambiar, 404 recurso ausente, 409 conflicto, 422 validación y 429 límite de frecuencia.

## Protección de datos

- RUT, contactos de apoderados, motivos de rechazo, códigos QR de retiro y aprobaciones de anulación se cifran con la `APP_KEY`. Las búsquedas usan HMAC con `PERSONAL_DATA_HMAC_KEY` y `DELIVERY_AUTHORIZATION_HMAC_KEY`.
- Firmas, fotografías y comprobantes se guardan en almacenamiento privado y solo se descargan por endpoints autorizados.
- Las respuestas JSON exponen solo los campos necesarios. Los archivos `.env` y las claves no se versionan.
- Si se rota la `APP_KEY`, la anterior debe quedar en `APP_PREVIOUS_KEYS` para poder descifrar los datos existentes.

## Modelo de datos

La base tiene 48 tablas. El diagrama completo, el diccionario y las restricciones están en `docs/evaluacion-final/cierre-final/Modelo_de_datos.pdf`, y el script de creación con datos ficticios en `docs/evaluacion-final/cierre-final/Base_de_datos.sql`.

![Modelo general](evaluacion-final/evidencias/modelo/png/01-general.png)

Migraciones de los CR:

| Migración | Cambio |
| --- | --- |
| `2026_12_08_000001_add_must_change_password_to_users_table` | CR-02: `users.must_change_password`. |
| `2026_12_08_000002_add_child_documents_and_duplicate_justification` | CR-04 y CR-05: tipo de documento, fin del índice único y justificación. |
| `2026_12_08_000003_add_subsidiary_pickup_and_id_scan_to_deliveries` | CR-06 y CR-07: retiro subsidiario y evidencia del escaneo. |
| `2026_12_08_000004_make_activity_logs_immutable` | CR-08: auditoría inmutable. |
| `2026_12_08_000005_add_rbac_scope_permissions` | CR-01 y CR-03: permisos de alcance y rol Supervisor. |
| `2026_12_08_000006_allow_guardians_without_run` | CR-07: apoderado sin RUN. |
| `2026_12_08_000007_separate_delivery_void_and_harden_audit_logs` | Permiso `deliveries.void` y mantenimiento de auditoría solo para el dueño de la tabla. |

## Despliegue

1. **Base de datos (Supabase).** El rol de la aplicación no puede alterar tablas, así que las migraciones se aplican en el SQL Editor con el rol `postgres`, después de un respaldo. Para los CR se ejecutaron, en orden, `deploy/supabase-migraciones-cr01-cr09.sql`, `deploy/supabase-migraciones-cr03-cr07-complemento.sql` y `deploy/supabase-migraciones-anulaciones-auditoria.sql`. Cada script corre en una transacción, y el segundo y el tercero se detienen si falta el anterior.
2. **Aplicación (Render).** Servicio web con el `Dockerfile` del repositorio. Las variables se configuran en el panel a partir de `deploy/produccion.env.example` (`APP_KEY`, claves HMAC, conexión a Supabase con TLS mediante `DB_SSLMODE`, `SESSION_DRIVER=database`, URL y dominios de Sanctum).
3. **Verificación.** `/up` debe responder 200. Después de cambiar permisos en la base, reinicia el servicio o ejecuta `php artisan permission:cache-reset`.

## Pruebas

| Prueba | Comando | Resultado (8-dic-2026) |
| --- | --- | --- |
| PHPUnit | `scripts/test/Run-DisposableTests.ps1 [-Filter X]` | 197 pruebas, 2.706 aserciones |
| E2E en Chrome | `scripts/test/Run-E2E.ps1` | 68 comprobaciones aprobadas |
| Estilo PHP | `php vendor/bin/pint --test` en `backend/` | Correcto |
| Frontend | `npx tsc -b` y `npx oxlint` en `frontend/` | Sin errores |

Los scripts de `scripts/test/` usan un clúster PostgreSQL local desechable y nunca la base de producción. Las salidas completas están en `docs/evaluacion-final/evidencias/cr/` y el detalle por CR en `docs/evaluacion-final/INFORME_CUMPLIMIENTO_CR.md`.

Consulta también el [manual de usuario](manual-usuario.md) y el [plan de mantenimiento](plan-mantenimiento.md).
