# Guion de defensa técnica: control de cambios CR-01 a CR-09

Duración sugerida: 12 a 15 minutos. Integrantes: David Saavedra y Franco Castro.

## 1. Apertura (1 minuto)

- Problema: la Municipalidad de San Joaquín coordina la entrega de juguetes a niños de 0 a 10 años con planillas que generan duplicados y retrasos.
- Solución: aplicación web con React 19 y TypeScript, API REST en Laravel 13 y PostgreSQL en Supabase.
- Después de la línea base, la Municipalidad entregó el Informe de Control de Cambios con nueve cambios obligatorios. Los mostraremos uno por uno, con su prueba automatizada.

## 2. Arquitectura en 30 segundos

React consume la API Laravel; nunca se conecta a la base. Laravel valida cada entrada, autoriza con permisos (Spatie Permission) y accede a PostgreSQL con Eloquent. Los cambios de esquema van en migraciones. Los datos de menores se cifran y se buscan por HMAC.

## 3. Demostración por CR (9 a 11 minutos)

Prepara dos ventanas: una con la sesión del Administrador y otra privada para la cuenta nueva. Usa solo datos ficticios.

| CR | Qué mostrar | Qué decir |
| --- | --- | --- |
| CR-01 | La pantalla de inicio de sesión no tiene enlace de registro. En **Usuarios**, crear un Encargado: la organización es obligatoria. | No hay ruta ni endpoint de registro público. Solo crean cuentas los roles con `users.create` (Administrador o Supervisor). |
| CR-02 | Iniciar sesión con la cuenta recién creada: aparece **Cambia tu contraseña**. Intentar una contraseña sin símbolo: se rechaza. | El middleware `EnsurePasswordChanged` bloquea todos los endpoints salvo cambiar contraseña, consultar la sesión y salir. También se activa al usar **Restablecer contraseña**. |
| CR-03 | En **Roles y permisos**, crear el rol "Educadora de jardín" con `scope.organization` y permisos de postulación. Volver a **Usuarios** y ver el rol en la lista. | El código ya no compara nombres de rol: comprueba permisos. El alcance (organización o punto) también es un permiso, así que un jardín infantil se incorpora sin tocar código. |
| CR-04 | En **Inscripciones**, elegir IPE como documento del niño; luego RUT con dígito verificador incorrecto: se rechaza. | `children.document_type` admite `rut` o `ipe`. Se valida el dígito verificador del RUT y el formato alfanumérico del IPE. La exportación indica el tipo de documento, nunca el número. |
| CR-05 | Inscribir de nuevo al mismo niño: aparece la advertencia. Escribir la justificación y confirmar: la inscripción queda **Observada**. En **Validación municipal**, aprobarla o rechazarla. | Se eliminó el índice único del documento; la inscripción observada no recibe juguete hasta su revisión. Un niño nunca recibe dos regalos: lo impide `campaign_effective_awards`. |
| CR-06 | En el teléfono, abrir **Entregas** por HTTPS, **Escanear cédula** y leer la cédula (QR o PDF417). Mostrar el ingreso manual de respaldo. | Se usa la cámara trasera: `BarcodeDetector` cuando el navegador lee PDF417 (Chrome en Android) y, si no, `zxing-wasm`, que lee QR y PDF417 en Safari de iPhone, Firefox y escritorio. Se guarda el formato y el SHA-256 del código como evidencia en el comprobante. |
| CR-07 | En **Entregas**, elegir **Retiro subsidiario (junta de vecinos)**, escribir la justificación y los datos del representante y firmar en pantalla. Abrir el comprobante. | Sirve cuando el tutor no tiene RUN (al inscribir se marca **No tiene RUN**). Queda la firma como imagen, la identidad cifrada del representante y la fecha y hora. |
| CR-08 | Abrir **Auditoría** con **Solo operaciones críticas**: se ven la creación de usuario, el rol nuevo, la duplicidad, el retiro subsidiario y el cambio de contraseña de la demostración. | Un disparador de PostgreSQL impide actualizar, borrar o truncar `activity_logs`; no hay endpoints de edición. Inicio y estadísticas se actualizan cada 30 segundos. |
| CR-09 | **Reportes > Proyección de compras**: cambiar el margen y exportar a Excel. | Se calcula la tasa real de entrega (entregados / inscritos) de campañas anteriores por territorio, edad y sexo y se proyectan los regalos de la próxima campaña. Sirve de base para la licitación. |

## 4. Calidad (1 minuto)

- PHPUnit sobre PostgreSQL desechable: ver el resultado vigente en `docs/evaluacion-final/INFORME_CUMPLIMIENTO_CR.md`.
- Recorrido E2E en Chrome (escritorio y móvil): 68 comprobaciones aprobadas.
- Pruebas por CR: `AccessControlChangesTest`, `DynamicRbacScopeTest`, `ChildDocumentAndDuplicateTest`, `SubsidiaryPickupAndIdScanTest`, `AuditTrailTest` y `MunicipalProjectionTest`.

## 5. Cierre (30 segundos)

Los nueve cambios están protegidos en el backend, no solo ocultos en la interfaz, y cada uno tiene su prueba. Lo pendiente se declara en el informe de cumplimiento, sección de pendientes.

## Preguntas probables

- **¿Por qué no se eliminó el rol Administrador del código?** Se conserva como rol protegido para impedir que el sistema quede sin administración (no se puede quitar el último Administrador activo). Las acciones se autorizan por permiso.
- **¿Qué pasa si dos inscripciones del mismo niño llegan a entrega?** La segunda entrega se rechaza en el servicio y en la base.
- **¿Cómo se agrega un jardín infantil?** Se registra la organización con tipo `jardin_infantil` y se crea un rol con `scope.organization`. No requiere código.
- **¿Se puede borrar la auditoría desde la base?** No con los usuarios de la aplicación: el disparador lo impide. Solo un mantenimiento autorizado puede activar la excepción y queda documentado.
