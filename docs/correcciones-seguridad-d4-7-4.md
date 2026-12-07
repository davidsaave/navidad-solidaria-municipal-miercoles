# D4.7.4 — Corrección de bloqueos de seguridad

**Fecha** · 25 de noviembre de 2026  
**Estado** · Correcciones verificadas en local. La infraestructura institucional de producción requiere aprobación.

## D4.7.4-A — Consumo independiente de PostgreSQL

La unicidad de `institutional_admin_authorizations` impedía repetir un expediente en la base actual. Restaurar una copia anterior borraba el consumo junto con el resto de los datos y permitía presentar el mismo expediente. El ensayo de D4.7.3 reprodujo esa aceptación.

La prueba local usa un diario que un custodio aprovisiona fuera de PostgreSQL y de su ciclo de respaldo. La política de confianza añade `ledger_id`, un UUID fijo por registro. El encabezado inicial se vincula a ese UUID y al de la instalación mediante HMAC-SHA-256. Cada línea encadenada contiene el UUID del expediente, la instalación, la operación, el SHA-256 del payload firmado y la hora UTC de reserva. El archivo separado `head` fija el último HMAC. Un bloqueo de archivo mantiene una sola escritura concurrente. Se verifica la cadena completa y su coincidencia con el punto de control antes de reservar. También se compara cada consumo visible en PostgreSQL con su operación y huella en el diario.

Se requieren tres archivos regulares preaprovisionados en `C:/ProgramData/NavidadSolidaria/authorization-journal` o en `/var/lib/navidad-solidaria/authorization-journal`. `entries` comienza vacío, `key` contiene 32 bytes aleatorios en Base64 y `head` comienza con el HMAC hexadecimal de `navidad-institutional-journal-v1\n<ledger_id>\n<installation_id>` seguido de LF. La clave del diario es independiente de la clave Ed25519 del propietario y de `APP_KEY`. El ensayo generó claves sintéticas y aprovisionó los archivos en un directorio temporal que quedó fuera de los directorios PostgreSQL y de ambos volcados. Las rutas de producción están fijas. Los comandos no crean, reemplazan ni reinicializan los archivos ausentes. El acceso al diario debe quedar reservado al ejecutor restringido y al custodio.

### Orden de la operación y recuperación ante fallos

1. Adquirir los bloqueos PostgreSQL y verificar instalación, identidad, elegibilidad y expediente. Comprobar que los consumos ya confirmados figuren en el diario.
2. Reservar el UUID con una escritura autenticada en `entries` y actualizar `head`. Ambos archivos se sincronizan antes de continuar. La reserva es irrevocable en el diario. Revalidar el expediente y la política antes de modificar usuarios, aprobaciones, sesiones y auditoría.
3. Confirmar PostgreSQL. El diario y PostgreSQL tienen garantías independientes. Si PostgreSQL revierte o el proceso muere tras la reserva, el expediente permanece bloqueado aunque falte el evento de éxito en PostgreSQL. Si una escritura parcial deja el diario y el punto de control divergentes, las operaciones siguientes se rechazan.
4. Usar `php artisan app:admin:reconcile-authorizations` para comparar sin modificar registros. `confirmed` identifica una reserva con fila PostgreSQL coincidente. `reserved_without_commit` obliga a revisar una operación revertida, interrumpida o ausente por restauración. `inconsistent` exige investigar una fila PostgreSQL que no coincide con el diario. Los dos últimos estados producen salida de fallo. Conservar los archivos para revisión, conciliar contra la evidencia de ejecución y mantener el UUID original bloqueado. Si se confirma que aún corresponde recuperar acceso, el propietario debe emitir un expediente nuevo tras revisar la situación actual.

Una reserva válida sin confirmación permanece bloqueada y auditable. Un problema de integridad, lectura o bloqueo del diario impide la operación. La protección demostrada conserva el diario y su punto de control mientras PostgreSQL retrocede. Si ambos archivos y PostgreSQL vuelven al mismo punto antiguo, la cadena puede seguir siendo válida y omitir consumos posteriores. Si se pierde un archivo, el comando queda cerrado. Ante pérdida o restauración conjunta se debe suspender la CLI, recuperar y reconciliar consumos desde una fuente independiente o revocar todos los expedientes anteriores y renovar la confianza antes de permitir otra recuperación.

## D4.7.4-B — Autorización después del bloqueo

La desactivación y el cambio de roles disponían de un bloqueo de fila común, pero autorizaban al actor antes de esperar. D4.7.3 reprodujo una desactivación y una concesión del rol Administrador después de que el actor perdiera la autorización. Altas, cambios de identidad y mutaciones de permisos tenían el mismo patrón de comprobación previa.

Las ocho mutaciones de `AdminUserManager` adquieren primero el bloqueo del rol Administrador y después las filas de destino y actor que correspondan. Se recarga el actor desde PostgreSQL y se comprueban generación de sesión, estado activo, vigencia, roles y permisos efectivos de guard `web` a partir de las relaciones recién consultadas. Las reglas de identidad, privilegios delegables, autoasignación y protección del último administrador se evalúan antes de la escritura. El seeder de la matriz de permisos usa el mismo bloqueo. Arranque, recuperación y conciliación conservan ese punto común. El diario se consulta después del bloqueo PostgreSQL. No hay una ruta inversa desde el diario hacia PostgreSQL.

## Verificaciones locales

Se reutilizaron los clústeres desechables PostgreSQL **17.12** de D4.7.3. El origen y las pruebas usaron `127.0.0.1:56448` y clúster `7711984165241620792`. La restauración usó `127.0.0.1:56449` y clúster `7711984193729568784`. Se verificaron identidad, directorio, rol efectivo y escucha en loopback. La copia temporal de código y los arneses quedaron sin `.env`. Los volcados anteriores y posteriores se restauraron en bases nuevas del segundo clúster. Las pruebas usaron expedientes, claves y cuentas sintéticos.

| Verificación | Resultado |
| --- | --- |
| Restauración posterior al consumo | El expediente se rechazó y la conciliación devolvió `confirmed`. |
| Restauración anterior al consumo | El expediente se rechazó y la conciliación devolvió `reserved_without_commit`. Cero filas de consumo y cero eventos de recuperación de éxito en la copia anterior. |
| Ausencia, integridad y corte de escritura | Se rechazaron un punto de control ausente, un HMAC incorrecto y un diario anterior a su punto de control. Tras fallar después de reservar y tras un fallo de auditoría SQL, no se pudo reutilizar el UUID. Se comprobó el resultado de conciliación y la aplicación de un expediente nuevo. |
| Concurrencia administrativa y consumo | Se rechazaron seis solicitudes tras observar el bloqueo. Casos: cuenta desactivada, rol retirado, aprobación vencida o revocada, permiso retirado y generación de sesión cambiada. Sin mutación del destino ni evento de éxito del actor. Renovación y revocación terminaron sin acceso en ambos órdenes. En el diario, dos procesos liberados por una barrera produjeron una reserva y un rechazo. Dos arranques y dos recuperaciones concurrentes produjeron, por operación, un éxito, un rechazo y un solo registro de aprobación, consumo y auditoría. |
| PHPUnit, suite completa e integrada | **129 pruebas, 1 735 aserciones**, incluido el ciclo integrado temporal de arranque, aprobación, expiración, recuperación y nuevo ingreso. La corrida específica de administración completó 25 pruebas y 221 aserciones, incluidas en la corrida completa. |
| Chrome | C1, C2, C3, C4, C5 y panel administrativo aprobados en Chrome. Los arneses cubrieron escritorio y móvil. El panel confirmó alertas, renovación y visibilidad por permisos. |
| Verificación estática | Pint, Oxlint, TypeScript y build de React aprobados. |

El inventario conserva **41 tablas y 28 migraciones**. Desde la base sintética de nueve tablas y tres entradas siguen pendientes **25**. Esta etapa reutilizó los esquemas ya ensayados y no añadió migraciones.

## Archivos modificados

| Archivo | Cambio |
| --- | --- |
| `backend/app/Services/InstitutionalConsumptionJournal.php` | Reserva durable, integridad y conciliación del diario. |
| `backend/app/Services/InstitutionalAuthorization.php` | Vinculación con el diario autorizado en la política. |
| `backend/app/Services/InstitutionalAdministration.php` | Reserva antes de las escrituras PostgreSQL y revalidación posterior. |
| `backend/app/Console/Commands/ReconcileInstitutionalAuthorizations.php` y `backend/bootstrap/app.php` | Conciliación de solo lectura por Artisan y registro del comando. |
| `backend/app/Services/AdminUserManager.php` y `backend/database/seeders/RolePermissionSeeder.php` | Bloqueo común y autorización sobre estado recién consultado. |
| `backend/tests/Feature/InstitutionalAdministrationTest.php` | Pruebas de ausencia, manipulación, reversión y no reutilización. |
| `docs/correcciones-seguridad-d4-7-4.md`, `docs/validacion-integral-d4-7-3.md` y `docs/implementacion-recuperacion-d4-7-2.md` | Resultados, aclaraciones de vigencia e infraestructura pendiente. |

## Infraestructura pendiente

Aprobar un servicio institucional de reservas monotónicas con operación condicional atómica y auditoría independiente, o un ejecutor con un diario duradero en una máquina y dominio de restauración distintos, almacenamiento inmutable y controles de escritura exclusivos. El ensayo local de archivos demuestra la semántica, pero no acredita alta disponibilidad, ACL de ejecución, durabilidad del almacenamiento ni independencia ante un desastre que alcance ambos dominios. Para incorporar instalaciones con consumos D4.7.2 existentes, conciliar un historial íntegro y comprobado con el nuevo registro o invalidar los expedientes de la etapa anterior, con procedimiento autorizado.

También se requieren custodia de claves, un procedimiento operativo de conciliación y aprobación del propietario antes de habilitar la recuperación institucional. Los controles remotos de D4.5 conservan su evaluación pendiente. Esta etapa no habilitó producción ni conectó a Supabase.

Los clústeres se detuvieron después del control final. Los lanzadores específicos de restauración y concurrencia y las capturas sintéticas de navegador quedaron en la carpeta temporal del ensayo D4.7.3–D4.7.4.
