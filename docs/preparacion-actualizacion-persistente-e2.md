# E2 — Preparación de la actualización de la demostración persistente

## Estado y alcance

La demostración principal será E1.3.1 en http://127.0.0.1:5175/login. Laravel seguirá usando el clúster PostgreSQL 17 local, la base navidad_solidaria_demo y el puerto 56455. E1.1 permanece instalada en la demostración persistente. El ensayo usó una copia fría de sus archivos, recuperada en loopback en el puerto 56553, y restauró el volcado a la base independiente e2_rehearsal en ese clúster de ensayo. Se verificaron identidad, ruta de datos, host, puerto y configuración efectiva de Laravel antes de migrar.

Se revisaron AGENTS.md y los informes de E1.2, E1.3, E1.3.1 y E1.3.2. El SHA-256 del paquete E1.3.1 coincidió con su verificador. Se usó ese paquete como fuente del backend del ensayo. [E1.2](correcciones-administrativas-e1-2.md) · [E1.3](programacion-entregas-e1-3.md) · [E1.3.1](correcciones-e1-3-1.md) · [E1.3.2](validacion-final-e1-3-2.md)

## Respaldo y conservación

El respaldo quedó en %LOCALAPPDATA%/NavidadSolidaria-D5/E2-pre-d7ef74782b58433e8350bf78a6d82f55. Contiene el volcado PostgreSQL en formato personalizado, siete archivos privados y doce archivos del diario, confianza y configuración del entorno, incluidas las credenciales protegidas por DPAPI. El manifiesto SHA-256 se verificó. Los siete archivos privados copiados al entorno de ensayo coincidieron con el origen y con el respaldo. Se comprobó la identidad de los archivos de seguridad con los originales. El testigo monotónico experimental de D5.2 pertenece a otro entorno y queda fuera del respaldo y del procedimiento de restauración.

La restauración reprodujo las 42 tablas y el historial de 31 migraciones. Las huellas de las filas de las 41 tablas de datos coincidieron antes y después de migrar, comparando todas las columnas originales. Esto conserva credenciales almacenadas, roles, permisos, aprobaciones, datos de beneficiarios, inscripciones, existencias, reservas, entregas, comprobantes, evidencias y auditorías.

Después de reiniciar PostgreSQL se verificaron 16 usuarios, 2 campañas, 102 inscripciones, 41 entregas, 41 comprobantes y 647 entradas de auditoría. La cuenta admin@ejemplo.cl conservó su ID, la elegibilidad, el rol Administrador y su aprobación vigente hasta el 23 de febrero de 2027 a las 07:06:44 UTC. La huella de usuarios incluyó el valor de credencial almacenado. No se probó la contraseña de Nicolás ni se cambió su estado.

## Migraciones y scripts preparados

| Migración pendiente | Efecto |
| --- | --- |
| 2026_11_29_000003_support_user_retirement_and_optional_activation_reference | Agrega la fecha de eliminación lógica de usuarios y permite aprobar sin referencia, conservando las referencias históricas. |
| 2026_11_29_000004_create_delivery_schedules | Crea la programación por campaña y punto con unicidad y horario ordenado. |

La copia quedó en **43 tablas y 33 migraciones**. Se aplicaron solo esas dos migraciones, en ese orden. El esquema inicial de programación queda vacío para los puntos históricos. Los horarios que correspondan se configuran desde la aplicación para las nuevas operaciones.

- Start.ps1 reconoce E1.3.1 cuando existe e2-state.json, exige el frontend fijado a esa versión y mantiene el bloqueo cuando existe e2-maintenance. Usa el mismo directorio PostgreSQL en cada arranque.
- Fixture.php verifica que E1.3.1 tenga las 43 tablas, el inventario completo de 33 migraciones y las dos entradas finales esperadas.
- Account.ps1 conserva el listado protegido existente y reconoce el bloqueo de mantenimiento. Las cuentas creadas por el usuario se gestionan en la aplicación y no requieren registrar la contraseña en el auxiliar.
- Stop.ps1 se reutiliza. Detiene únicamente los procesos acreditados y conserva el directorio de datos. Los scripts de inicio y detención no ejecutan migraciones ni seeders.

Se ensayaron las copias de los scripts con aislamiento de raíz, base y puertos. El auxiliar de cuentas respondió. Se detuvieron y volvieron a iniciar React, Laravel y PostgreSQL. El frontend respondió HTTP 200 y la preparación CSRF HTTP 204 después del reinicio. Los marcadores de E2 se crearon únicamente en la copia de ensayo.

## Validaciones

- PHPUnit completo en clúster sintético independiente, incluida concurrencia. **141 pruebas y 1.734 aserciones**.
- Chrome en el entorno sintético de 5189. Tres roles, alta de punto y programación, duplicados, registro de juguetes y beneficiarios, reserva, actualización automática, restricciones por punto, firma táctil emulada, confirmación y comprobante. Se comprobó la conservación de la hora histórica al reprogramar.
- PHPUnit cubrió altas de usuarios, aprobación individual sin referencia, eliminación lógica, autenticación y controles de roles. Los ensayos que escriben datos de negocio usaron exclusivamente bases sintéticas.
- Laravel Pint, Oxlint, TypeScript y compilación de React finalizaron correctamente. Validación de sintaxis de PHP y PowerShell para los scripts de inicio, detención, cuentas y verificación de esquema.

## Corte y recuperación tras autorización

1. Mantener cerradas las escrituras durante el corte. Verificar identidad del destino, paquete, respaldo y manifiesto. Si hubo altas nuevas desde este ensayo, obtener y verificar un respaldo actualizado antes de migrar.
2. Activar e2-maintenance, preservar el runtime E1.1 y su frontend, y preparar la copia verificada de E1.3.1 sin reemplazar el directorio PostgreSQL ni los archivos privados. Mantener separados el diario y la política de confianza.
3. Aplicar las dos migraciones por nombre en el destino acreditado. Verificar inventario, huellas de datos, archivos privados, elegibilidad de Nicolás y arranque en 5175. Registrar e2-state.json y retirar el mantenimiento solo cuando la verificación se complete.
4. Si falla un paso, detener los servicios y mantener el marcador. Preservar el estado del fallo. Verificar la recuperación en una copia aislada antes de tocar el original. Si hace falta revertir datos, restaurar el volcado verificado en un clúster separado, cotejar el directorio privado y el runtime compatible, y volver al servicio solo después de conciliar el diario y la confianza. Una restauración del diario o un cambio al original requiere autorización específica.

Se conservaron los paquetes previos. La fase de preparación no aplicó migraciones al destino persistente, no modificó backend/.env y no se conectó a Supabase. Costo adicional de **$0 CLP**.
