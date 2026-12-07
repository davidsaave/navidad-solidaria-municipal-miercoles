# D4.7.3 — Validación integral de continuidad administrativa

**Actualización D4.7.4.** Las correcciones de ambos hallazgos se verificaron en clústeres desechables. El paso a producción requiere aprobar la infraestructura independiente. [Resultados D4.7.4](correcciones-seguridad-d4-7-4.md)

**Fecha** · 25 de noviembre de 2026  
**Estado** · Validación local completada. Producción bloqueada por dos hallazgos reproducidos.

## Entornos y aislamiento

| Uso | Endpoint | Identificador PostgreSQL | Bases |
| --- | --- | --- | --- |
| Actualización, PHPUnit y navegador | `127.0.0.1:56448` | `7711984165241620792` | `d473_upgrade`, `d473_tests`, `d473_browser`, `d473_browser2` |
| Restauración y ensayo de reutilización | `127.0.0.1:56449` | `7711984193729568784` | `d473_copy`, `d473_prior` |

Se crearon dos clústeres PostgreSQL **17.12** con directorios distintos, escucha en loopback y autenticación SCRAM. Se comprobó la identidad desde `pg_controldata` y SQL. Los guardas validaron host, puerto, base, rol de sesión y efectivo, directorio e identificador antes de migrar, restaurar o iniciar las aplicaciones de prueba. La copia temporal de Laravel quedó sin `.env`. Se adaptaron tres guardas de pruebas que fijaban destinos históricos y el lanzador de navegador para que utilizaran exclusivamente las bases de esta etapa. Las fuentes funcionales y las migraciones del repositorio se conservaron.

## Actualización y catálogo

En un clúster nuevo se restauró el respaldo **sintético** inicial de D4.4. Se comprobaron nueve tablas, las tres migraciones base en el orden esperado y dos usuarios sintéticos. Se aplicaron **25 migraciones pendientes** y se verificó que el historial final coincidiera con los 28 archivos del repositorio. El destino quedó con **41 tablas, 28 migraciones, 203 restricciones, 67 claves foráneas y 157 índices**. Cero restricciones sin validar e índices inválidos. Las huellas de todas las columnas originales de ambos usuarios coincidieron antes y después de migrar. Ambos quedaron inactivos y sujetos a revisión individual, y la tabla de aprobaciones quedó vacía al cierre del ensayo de actualización. La reproducción parte del estado sintético documentado y deja fuera la infraestructura, las ACL administradas y las superficies remotas de Supabase.

## Pruebas funcionales y firma

| Verificación | Resultado |
| --- | --- |
| PHPUnit 12.5.44, suites completas Unit y Feature | **126 pruebas, 1 696 aserciones**. Incluyó autenticación, usuarios, roles, permisos, campañas, menores y apoderados, inscripciones, juguetes, inventario, proveedores, compras y recepciones, asignaciones, entregas, evidencias, dashboard y reportes. Incluyó las pruebas de concurrencia PostgreSQL del repositorio. |
| Ciclo administrativo integrado adicional | **1 prueba, 22 aserciones**. Arranque desde una instalación acreditada, denegación inicial de cuenta histórica, aprobación individual y habilitación separada, login, alerta, renovación, revocación de sesión, vencimiento exacto del último administrador, pérdida de continuidad, recuperación firmada y nuevo login. El expediente de recuperación y el archivo de confianza se emitieron para el instante simulado posterior al vencimiento. |
| Firma criptográfica | La suite cubrió firmas válidas e inválidas, expedientes alterados, claves ajenas o desconocidas, expedientes vencidos o revocados, entorno, identidad y operación divergentes, consumo único y prohibición de suministrar una clave por CLI. Se usaron claves Ed25519 efímeras con PHP Sodium. |
| Vigencia y rotación de confianza | **7 controles adicionales**. Se rechazaron archivos ausentes, inválidos o vencidos. Durante la rotación se aceptaron ambas claves confiables. Tras retirar la anterior, se rechazó su firma y siguió aceptándose la nueva. |
| Pint, Oxlint, TypeScript y build | Pint pasó sobre aplicación, configuración, migraciones y rutas. `npm run lint` pasó con Oxlint. `npm run build` completó `tsc -b` y Vite. |
| Navegador | Chrome en escritorio (1440 × 1000) y móvil (390 × 844). Pasaron C1, C2, C3, C4, C5 y el arnés administrativo de alertas, renovación y visibilidad por permisos. C1 y administración pasaron en la segunda base de navegador. |

La primera preparación temporal omitió archivos de Laravel y metadatos de Composer. Se repusieron desde las dependencias ya instaladas. Un primer ensayo de navegador quedó interrumpido por la captura de registros del servidor en PowerShell. Se repitió C1 en una base nueva. Estos ajustes se limitaron a los arneses.

## Concurrencia y transacciones

| Carrera observada | Resultado |
| --- | --- |
| Dos arranques con expedientes distintos | Dos conexiones esperando el bloqueo. Un éxito, un rechazo, una aprobación, un consumo y un evento. |
| Dos recuperaciones con expedientes distintos | Dos conexiones esperando el bloqueo. Un éxito, un rechazo, una aprobación, un consumo y un evento. |
| Actor desactivado mientras espera para renovar | Denegado. La aprobación quedó sin cambios. |
| Actor degradado mientras espera para revocar | Denegado. La aprobación quedó sin cambios. |
| Actor desactivado mientras espera para desactivar otra cuenta | **Defecto reproducido.** La operación en espera modificó la otra cuenta. |
| Actor degradado mientras espera para asignar el rol Administrador | **Defecto reproducido.** La operación en espera concedió el rol a la cuenta objetivo. |
| Renovación frente a revocación de la misma aprobación | En ambos órdenes se revocó la última decisión y el acceso final quedó denegado. Si ganó la revocación, la renovación fue rechazada. Si ganó la renovación, se revocó la decisión nueva. |

La suite comprobó la reversión de la recuperación al forzar un fallo de auditoría. Se conservaron la aprobación anterior, las credenciales y la sesión y se revirtió el consumo. También se verificó el rechazo de una sesión antigua tras reinsertarla. El bloqueo compartido ordena las escrituras, pero `AdminUserManager::updateStatus()` y `syncRoles()` conservan la decisión de autorización tomada antes de adquirirlo. Se recomienda releer el actor bajo bloqueo y comprobar elegibilidad, permiso, rol y generación de sesión antes de escribir. Revisar las demás operaciones que solo comprueban permisos antes de entrar en la transacción y repetir las carreras tras una corrección autorizada.

## Respaldo, restauración y consumo después de restaurar

Se tomaron dos volcados PostgreSQL en formato custom, antes y después del consumo de un expediente sintético. El respaldo posterior se acompañó del ZIP del volumen privado del mismo corte, con tres evidencias sintéticas. Ningún respaldo incluyó claves privadas institucionales. Se restauraron ambos volcados, en bases vacías de un segundo clúster verificado, con transacción única y detención ante error.

La restauración posterior coincidió con el origen en las huellas y recuentos de **41 tablas**, incluido el historial de aprobaciones, el registro de instalación, el expediente consumido y la auditoría. Coincidieron el valor y el indicador de llamada de **30 secuencias**, y las rutas y SHA-256 de los **3 archivos privados**. El mismo expediente se rechazó al volver a presentarlo en esa restauración.

**Bloqueo de producción reproducido.** En el respaldo anterior al consumo, el mismo expediente se volvió a aceptar. La copia antigua restauró tanto la inelegibilidad administrativa como la ausencia del consumo. El registro dentro de la base conserva la unicidad en operación normal, pero retrocede junto con la base.

Se propone mantener un registro monotónico de expedientes reservados y consumidos fuera de la base y del dominio de restauración. Antes de aplicar un expediente, exigir una reserva única en ese registro y rechazar en caso de falta de disponibilidad o discrepancia. Las reservas con resultado incierto deben quedar bloqueadas hasta conciliación. Como control de recuperación, mantener el comando cerrado después de cualquier restauración hasta conciliar los consumos posteriores al punto de respaldo y distribuir una política de confianza actualizada.

La revocación de expedientes y claves fuera de línea surte efecto cuando el destino recibe el archivo de confianza actualizado. Una copia anterior del archivo aún vigente puede aceptar una autorización hasta que reciba la actualización o expire. Retirar una clave tampoco modifica retroactivamente aprobaciones ya consumidas.

## Requisitos pendientes de producción

- Corregir la autorización de mutaciones administrativas tras adquirir el bloqueo y cerrar la reutilización posterior a una restauración. Repetir las pruebas con conexiones independientes y restauraciones anteriores al consumo.
- Acreditar la custodia independiente de claves, el alcance del operador, la distribución y vigencia del archivo de confianza y los objetivos de recuperación.
- Resolver los controles de runtime, permisos, Data API, Realtime y TLS de D4.5 mediante una etapa autorizada. La validación local no acredita el destino remoto.
- Autorizar las correcciones funcionales y los ensayos posteriores. Esta validación no corrigió los defectos encontrados.

Los dos clústeres se detuvieron tras verificar nuevamente su identidad. La etapa no se conectó a Supabase ni utilizó cuentas reales, bases protegidas o claves institucionales.
