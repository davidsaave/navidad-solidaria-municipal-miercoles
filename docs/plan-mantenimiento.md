# Plan de mantenimiento

Navidad Solidaria Municipal (Laravel 13, React 19, PostgreSQL en Supabase, despliegue en Render). Este plan complementa el [manual de seguridad y mantenimiento](manual-seguridad-mantenimiento.md) e incorpora los controles de los cambios CR-01 a CR-09.

## 1. Objetivo y alcance

Mantener el sistema disponible, seguro y conforme a la línea base del Informe de Control de Cambios durante cada campaña navideña y entre campañas. Cubre el backend Laravel, el frontend React, la base PostgreSQL, el almacenamiento privado de evidencias, la configuración de Render y Supabase, y la documentación.

## 2. Responsables

| Rol | Responsabilidad |
| --- | --- |
| Administrador del sistema (municipalidad) | Cuentas, roles y permisos, revisión de auditoría, decisiones de duplicidad, aprobación de cambios. |
| Equipo de desarrollo | Correcciones, migraciones, pruebas, despliegues y documentación técnica. |
| Encargado de infraestructura | Render, Supabase, respaldos, claves y monitoreo. |

## 3. Tipos de mantenimiento

| Tipo | Ejemplos en este sistema | Disparador |
| --- | --- | --- |
| Correctivo | Error en una regla de entrega, falla de exportación, lector de cédula que no reconoce un formato. | Incidente o reporte de usuario. |
| Preventivo | Actualizar dependencias con avisos de seguridad, revisar índices y planes de consulta, depurar sesiones y archivos temporales. | Calendario (sección 4). |
| Adaptativo | Nuevo tipo de organización (por ejemplo, jardines infantiles) mediante un rol con `scope.organization`, cambios en el formato de la cédula, nueva versión de PHP o PostgreSQL. | Cambio normativo o tecnológico. |
| Perfectivo | Mejoras de proyección de compras (CR-09), nuevos reportes, mejoras de accesibilidad. | Solicitud municipal aprobada. |

## 4. Calendario

| Frecuencia | Tarea | Verificación |
| --- | --- | --- |
| Diaria (durante la campaña) | Revisar en **Auditoría** las operaciones críticas: creación de usuarios, cambios de roles y permisos, duplicidades justificadas, retiros subsidiarios y cambios de contraseña. | Sin eventos inesperados; cada retiro subsidiario tiene justificación y firma. |
| Diaria (durante la campaña) | Revisar la cola de **Validación municipal** (inscripciones observadas por duplicidad, CR-05). | Ninguna observada con más de 48 horas sin decisión. |
| Semanal | Revisar cuentas activas y sus roles; desactivar las que ya no se usan. | Listado coherente con el personal vigente. |
| Semanal | Comprobar el respaldo de Supabase y del almacenamiento privado. | Respaldo reciente y legible. |
| Mensual | `composer audit` y `npm audit`; aplicar parches en una rama, con la batería completa de pruebas. | Sin vulnerabilidades altas abiertas. |
| Mensual | Revisar el tamaño de `activity_logs` y el índice `activity_logs_created_at_index`. | Consultas de auditoría bajo 1 segundo. |
| Antes de cada campaña | Ejecutar la batería completa (PHPUnit, E2E, `tsc`, `oxlint`) y una restauración de prueba en una base aislada. | Todas las pruebas aprobadas. |
| Antes de cada campaña | Actualizar los datos históricos y revisar la proyección de compras (CR-09) con las tasas reales de la campaña anterior. | Proyección exportada y aprobada por la municipalidad. |
| Después de cada campaña | Cerrar y archivar la campaña, exportar la rendición y los reportes, y conservar las evidencias según la política de retención. | Archivos en la ubicación municipal autorizada. |
| Anual | Rotar `APP_KEY` (con la anterior en `APP_PREVIOUS_KEYS`), las claves HMAC y las contraseñas de servicio; revisar los permisos de cada rol. | Datos cifrados legibles tras la rotación. |

## 5. Procedimiento de cambio

1. Registrar la solicitud y su justificación (código CR o incidente).
2. Crear una rama desde `master` e implementar el cambio. Todo cambio de esquema va en una migración de Laravel; nunca se edita la base a mano.
3. Escribir o ajustar pruebas: PHPUnit para reglas y permisos de backend, E2E para el flujo en pantalla.
4. Ejecutar `scripts/test/Run-DisposableTests.ps1`, `php vendor/bin/pint --test`, `npx tsc -b`, `npx oxlint` y `scripts/test/Run-E2E.ps1`.
5. Regenerar `Base_de_datos.sql` (`scripts/docs/Build-BaseDatosSql.ps1`) y el modelo (`scripts/docs/Build-ModeloDatos.ps1`) si cambió el esquema.
6. Revisar que el commit no contenga secretos ni datos personales: el repositorio es público.
7. Aplicar las migraciones en Supabase con el rol dueño de las tablas (SQL Editor o `php artisan migrate --force` con credenciales autorizadas), después de un respaldo.
8. Desplegar en Render y verificar en la URL pública: `/up`, inicio de sesión y el flujo afectado.
9. Registrar el resultado y actualizar la documentación (manual de usuario, informe).

## 6. Reglas que el mantenimiento no debe romper

- **Auditoría inmutable (CR-08).** La función de disparador `protect_activity_logs` impide actualizar, borrar o truncar `activity_logs`. Las tareas de mantenimiento autorizadas que necesiten modificarlos deben ejecutar `set_config('nsm.audit_maintenance', 'on', true)` dentro de una transacción y quedar documentadas.
- **Un regalo por niño (CR-05).** La tabla `campaign_effective_awards` y las validaciones de entrega bloquean la doble entrega aunque existan inscripciones duplicadas justificadas.
- **Permisos y no roles (CR-03).** Las autorizaciones se comprueban con permisos. No se deben volver a escribir comparaciones con el nombre de un rol en el código.
- **Cambio obligatorio de contraseña (CR-02).** El middleware `EnsurePasswordChanged` debe seguir activo en todas las rutas autenticadas.
- **Datos de menores.** RUT, IPE, RUN de representantes y contactos se guardan cifrados con HMAC de búsqueda. No se exportan ni se registran en claro.

## 7. Monitoreo e incidentes

- Render: revisar los registros del servicio y la ruta `/up` después de cada despliegue.
- Supabase: revisar conexiones, uso de disco y advertencias del Security Advisor (RLS y Data API).
- Ante un incidente: conservar evidencias y horas, limitar los accesos afectados (desactivar la cuenta incrementa `session_generation`), revisar la auditoría, corregir con el procedimiento de la sección 5 y registrar la resolución.

## 8. Respaldo y recuperación

- Antes de cada migración y al cierre de cada campaña se exporta un respaldo lógico (`pg_dump`) a una ubicación municipal cifrada. Los respaldos automáticos de Supabase dependen del plan contratado: verifícalos en el panel.
- Las claves (`APP_KEY`, `PERSONAL_DATA_HMAC_KEY`, `DELIVERY_AUTHORIZATION_HMAC_KEY`) se custodian aparte de los respaldos: sin ellas los datos cifrados no se pueden leer.
- La restauración se ensaya primero en una base aislada y se coteja el historial de migraciones antes de usarla.
