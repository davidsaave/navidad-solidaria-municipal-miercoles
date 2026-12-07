# E2.1 — Actualización de la demostración persistente

## Resultado

E1.3.1 quedó instalada y en ejecución en http://127.0.0.1:5175/login. La API local usa 127.0.0.1:8015. Se conservó PostgreSQL 17 en 127.0.0.1:56455, la base navidad_solidaria_demo y su directorio de datos original. Se verificaron la identidad del clúster, el rol local y la conexión efectiva de Laravel. El corte mantuvo la aplicación detenida hasta completar las comprobaciones de esquema y datos.

## Respaldo previo

El respaldo actualizado quedó en %LOCALAPPDATA%/NavidadSolidaria-D5/E21-pre-1c87be5447e24173a766ef5af41b3669. Se conservaron los respaldos anteriores.

- El volcado PostgreSQL se obtuvo de una copia fría recuperada en un clúster temporal verificado. La restauración en una base desechable reprodujo las 42 tablas y las 31 migraciones. Se comparó el destino persistente con ese respaldo antes de aplicar cambios.
- Se verificó por SHA-256 el conjunto de 20 archivos, incluido el volcado, siete archivos privados y doce archivos de seguridad y configuración. Se cotejaron las copias con sus originales.
- La comparación de todas las filas con el respaldo previo de E2 no detectó cambios. El runtime E1.1 quedó preservado bajo backend-e11-before-e21. El diario y la política de confianza conservaron sus archivos y ubicaciones.

## Migraciones y conservación

Se aplicaron únicamente las dos migraciones autorizadas, previamente repetidas en la restauración de ensayo.

| Migración | Efecto |
| --- | --- |
| 2026_11_29_000003_support_user_retirement_and_optional_activation_reference | Eliminación lógica de usuarios y aprobación individual con referencia opcional. |
| 2026_11_29_000004_create_delivery_schedules | Tabla de programación por campaña y punto de entrega. |

El resultado fue de **43 tablas y 33 migraciones**. Coincidieron las huellas de las columnas originales de las 41 tablas de datos. Se conservaron 16 usuarios, 102 inscripciones, 41 entregas, 41 comprobantes y 647 entradas de auditoría. Se verificaron los siete archivos privados y los controles de seguridad después de instalar y reiniciar. La tabla nueva de programación quedó vacía. Los puntos históricos conservan su estado y sus horarios se registrarán cuando corresponda.

La cuenta **admin@ejemplo.cl** conservó su identificador, su credencial almacenada, el rol Administrador y su aprobación vigente hasta el 23 de febrero de 2027 a las 07:06:44 UTC. Laravel confirmó que cumple las condiciones para iniciar sesión. No se usó ni se modificó su contraseña.

## Validaciones y uso

- Los scripts preparados en E2 iniciaron y detuvieron Laravel, React y PostgreSQL sobre la base original. Se verificó nuevamente el inventario y las huellas de los registros históricos después de reiniciar. Las tablas técnicas de sesiones y caché se excluyeron de la segunda comparación porque su contenido puede cambiar durante el funcionamiento normal.
- El frontend respondió HTTP 200 y la ruta de preparación CSRF de Laravel respondió HTTP 204. Se inició Chrome con la URL de ingreso y se dejó la demostración disponible.
- Después del corte se repitió Chrome en el entorno sintético de 5189. Aprobaron las tres sesiones de rol, el alta programada, los duplicados, el inventario, el refresco, la firma táctil emulada y el comprobante.
- Se conservan las evidencias de E1.3.2 y las pruebas de E2, incluidas 141 pruebas y 1.734 aserciones de PHPUnit, concurrencia, validación de usuarios, los tres roles en Chrome, Pint, Oxlint, TypeScript y la compilación de React. Las pruebas que cambian datos de negocio usan un entorno separado.
- El almacenamiento permanente quedó en el directorio original. Cerrar sesión o el navegador no cambia esa ubicación. El reinicio físico del equipo no se ejecutó. La firma táctil se verificó con emulación y queda pendiente en un dispositivo físico.

Para reabrir la demostración usa scripts/demo/Start.ps1. Para detenerla usa scripts/demo/Stop.ps1. No se requiere inicializar, restaurar ni ejecutar migraciones al iniciar. El auxiliar Account.ps1 conserva su catálogo protegido de cuentas de prueba. Las cuentas creadas manualmente siguen disponibles en la misma base.

## Entrega y recuperación

Se retiró el marcador de mantenimiento después de comprobar el esquema y la integridad. Si se detecta una inconsistencia posterior, detén los servicios, conserva la evidencia y verifica la recuperación en un clúster separado con el volcado y el runtime anterior. Concilia el diario y la confianza antes de reabrir. [Procedimiento de preparación y recuperación](preparacion-actualizacion-persistente-e2.md) · [Evidencias E1.3.2](validacion-final-e1-3-2.md)

El paquete consolidado está en entrega-e2.1 junto a su SHA-256. Se conservaron los paquetes anteriores. backend/.env se verificó intacto. No hubo conexión a Supabase, cambios a las cuentas existentes, commits ni despliegues. Costo adicional de **$0 CLP**.
