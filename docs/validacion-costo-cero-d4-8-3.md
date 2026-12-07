# D4.8.3 — Ensayo integral local de costo cero

**Fecha** · 25 de noviembre de 2026  
**Estado** · Validación local satisfactoria dentro del dominio ensayado. Producción institucional pendiente de autorización e infraestructura.  
**Costo adicional** · **$0 CLP**.

## Entornos y aislamiento

Se revisaron AGENTS.md, README.md y las referencias de costo cero, infraestructura, correcciones y validación integral. Se usaron herramientas locales ya instaladas y datos sintéticos. La copia temporal para ejecutar pruebas no incluyó `.env`. Se conservó el trabajo directamente en el repositorio de Documents. El único archivo del repositorio creado por la etapa es este informe. [Estrategia de costo cero](estrategia-costo-cero-d4-8-2.md)

| Clúster PostgreSQL 17.12 nuevo | Endpoint | Identificador | Bases desechables |
| --- | --- | --- | --- |
| Origen, regresión y navegación | `127.0.0.1:56450` | `7711995079940198472` | `d483_tests`, `d483_browser`, `d483_browser2`, `d483_upgrade` |
| Restauraciones | `127.0.0.1:56451` | `7711995105745298624` | `d483_copy`, `d483_prior`, `d483_joint` |

Se verificaron el identificador con `pg_controldata` y SQL, el directorio real, la escucha en loopback, el puerto, la base y el rol efectivo y de sesión `d483_local`. Las aperturas usaron autenticación SCRAM y el lanzador comprobó la configuración efectiva de Laravel. Se verificó que las bases de restauración estuvieran vacías. El diario, la política y el testigo se ubicaron en directorios temporales separados de los datos PostgreSQL. Se excluyeron de los volcados SQL. Las claves privadas Ed25519 fueron efímeras y se usaron en memoria.

Se aplicaron las **28 migraciones existentes** en las bases nuevas de pruebas y navegador. Se verificaron el orden del historial, **41 tablas**, 203 restricciones, 67 claves foráneas y 157 índices, con cero índices inválidos y restricciones sin validar. Para el ensayo de recuperación se restauró primero el punto sintético previo al consumo de D4.7.3 tras cotejar su SHA-256. Después se generaron en D4.8.3 dos respaldos nuevos, anterior y posterior al consumo de otro expediente sintético. El ensayo no modifica el inventario de 25 migraciones pendientes en el último estado remoto conocido. [Inventario y referencia D4.7.3](validacion-integral-d4-7-3.md)

## Diario, concurrencia y restauración

| Escenario | Resultado observado |
| --- | --- |
| Reserva y duplicado | Una reserva durable por UUID e instalación. La repetición se rechazó. |
| Dos procesos simultáneos sobre el diario | Una barrera liberó dos procesos y el diario aceptó una única reserva. El segundo proceso fue rechazado. |
| Fallo entre reserva y confirmación | Las pruebas de PHPUnit comprobaron reversión PostgreSQL tras error y conservación del UUID bloqueado en el diario. También se verificó la conciliación de una reserva sin confirmación y que un expediente nuevo puede tramitarse por separado. |
| Interrupción o manipulación | La suite rechazó un punto de control ausente, contenido manipulado y un diario que no coincidía con su punto de control. No recreó el archivo ausente. |
| Respaldo PostgreSQL posterior al consumo | El expediente repetido se rechazó y se clasificó `confirmed`. |
| Respaldo PostgreSQL anterior al consumo | Con el diario y el testigo al día se rechazó el mismo expediente. La conciliación devolvió `reserved_without_commit`. La base restaurada conservó cero filas de consumo y cero eventos de recuperación exitosos para ese expediente. |
| Retroceso conjunto | **Límite reproducido.** En una tercera base restaurada al punto anterior, se repusieron también el diario vacío con su punto de control válido y la política con el testigo firmado del mismo momento anterior. El mismo expediente se volvió a aceptar y produjo un nuevo evento de recuperación en esa copia sintética. |
| Concurrencia administrativa | Los seis casos de cambio de estado, rol, permiso, revocación, vencimiento o generación mientras el actor esperaba el bloqueo se rechazaron sin escritura ni evento de éxito. En ambos órdenes de renovación frente a revocación, el acceso final quedó denegado. Dos arranques y dos recuperaciones concurrentes produjeron, respectivamente, un éxito, un rechazo y un solo consumo auditado. |

Las reservas sin confirmación se conservaron para conciliación. El restablecimiento deliberado de archivos en el caso de retroceso conjunto fue una operación del arnés sobre una copia nueva, fuera de los comandos administrativos. La separación de directorios en un computador no garantiza separación de custodia ni supervivencia a un retroceso común. [Correcciones del diario y autorización bajo bloqueo](correcciones-seguridad-d4-7-4.md)

## Ancla de confianza y recuperación

El testigo fue un **prototipo temporal**, separado del archivo de política y del diario. El arnés verificó firmas Ed25519 distintas para manifiesto y testigo y exigió coincidencia exacta de la instalación, época, versión y digest antes de permitir el uso de la política por el servicio real. Se ensayaron las posiciones 1, 2 y 3. La versión 2 aceptó temporalmente la clave anterior y la nueva. En la versión 3 se rechazaron la clave retirada y un UUID revocado, y se aceptó un expediente vigente de la clave nueva. También se rechazaron una política anterior aún firmada, una versión adelantada, una versión reemplazada, firmas alteradas en la política y el testigo y la ausencia del testigo. La recuperación con el prototipo siguió usando el diario, PostgreSQL y la auditoría de Laravel. El prototipo no forma parte de los comandos desplegables. [Diseño y alcance institucional D4.8](infraestructura-institucional-d4-8.md)

El ciclo administrativo verificó aprovisionamiento inicial, arranque firmado, rechazo de una cuenta histórica pendiente, registro individual de aprobación, habilitación por separado, login, alerta, renovación y revocación. El último administrador perdió acceso al vencimiento exacto. La recuperación firmada exigió un nuevo login, rechazó la reutilización e invalidó la sesión anterior. La corrida dirigida cotejó los eventos de arranque, aprobación, habilitación, renovación, revocación, recuperación y login con las cuentas sintéticas. La suite también cubrió el rechazo de una cookie antigua reinsertada después de la recuperación.

## Regresión

| Verificación | Resultado |
| --- | --- |
| PHPUnit 12.5.44, suites completas Unit y Feature | **129 pruebas, 1 735 aserciones**, sin fallos ni errores. Incluyó el ciclo temporal, autenticación, gestión de usuarios, activación, recuperación, permisos y concurrencia PostgreSQL. En la copia temporal se adaptaron tres guardas que referían a una base de etapas anteriores. |
| Ciclo dirigido con auditoría y reutilización explícitas | **1 prueba, 31 aserciones**. Repite el ciclo incluido en la suite con aserciones adicionales. |
| Pruebas adicionales | Los lanzadores de dos procesos, las restauraciones en PostgreSQL y el prototipo del testigo pasaron los resultados esperados, incluida la reproducción del límite de retroceso conjunto. No se suman a las cifras de PHPUnit. |
| Pint, Oxlint, TypeScript y build | Pint pasó sobre aplicación, configuración, rutas y migraciones. `npm run lint` pasó con Oxlint. `npm run build` completó `tsc -b` y Vite. |
| Chrome | C1, C2, C3, C4 y C5 aprobados en Chrome. El panel administrativo pasó en escritorio (1440×1000) y móvil (390×844), con alertas, confirmación de renovación y visibilidad por permiso. Los arneses C1–C5 incluyeron controles de ambas resoluciones. |

El lanzador inicial del navegador 2 necesitó incluir explícitamente su base en la lista permitida. El primer intento del ensayo de restauración se detuvo antes de escribir por la codificación de una marca de salida de PowerShell. Se confirmó el destino vacío y se sustituyó la marca por ASCII. Las correcciones se limitaron a los arneses temporales.

## Preparación de una demostración futura

Se propone el siguiente recorrido coherente. La preparación de datos queda pendiente de autorización. Se requerirá una nueva base identificada, un reloj de demostración de referencia o fechas relativas reproducibles, almacenamiento privado descartable y credenciales efímeras. Para ver el panel y los reportes agregados se usará un administrador de demostración. Una sesión operativa y una de entrega mostrarán el alcance de permisos.

| Área | Datos sintéticos y recorrido |
| --- | --- |
| Login, usuarios y continuidad | Dos cuentas administradoras nominativas, una operativa y una de entrega. Una aprobación cercana al vencimiento y otra vigente. Iniciar sesión, cambiar de rol mediante cuentas separadas y mostrar una acción permitida y otra denegada. Preparar la contraseña y las claves fuera del repositorio. |
| Campañas, sectores y puntos | Una campaña abierta centrada en la fecha de referencia y una cerrada para comparar vencimientos y estadísticas. Dos sectores con tres puntos de entrega. |
| Niños, apoderados e inscripciones | Seis menores ficticios de 1 a 10 años en la fecha de campaña y apoderados ficticios, con un vínculo alternativo. Seis inscripciones en la campaña abierta, distribuidas en dos puntos. Usar identificadores sintéticos y prescindir del RUT donde el formulario lo permita. |
| Catálogo, inventario, proveedores, compras y recepciones | Dos categorías, dos juguetes y un proveedor ficticio. Una compra con recepción parcial de 12 de 16 unidades, distribuidas entre dos puntos, y una compra en borrador. El borrador deja el inventario intacto. |
| Asignaciones, entregas y comprobantes | De las seis inscripciones, dos entregadas, dos asignadas y dos pendientes de asignación. Una entrega con apoderado registrado y otra autorizada con evidencia privada sintética. Mostrar un comprobante por entrega y el rechazo de acceso a evidencia sin permiso. Con 12 unidades recibidas y 2 entregadas, el saldo físico es 10. Con 2 reservadas quedan 8 disponibles. |
| Dashboard, estadísticas y reportes | Mostrar seis inscripciones, dos entregas, dos reservas, saldo físico 10 y disponible 8. Contrastar filtros por campaña y punto, estadísticas y exportación de un reporte con los mismos datos. |

## Requisitos institucionales y cierre

El ensayo es suficiente para continuar hacia una demostración con datos sintéticos. La autorización de producción es una decisión separada. La municipalidad debe acreditar un registro de consumo y un testigo monotónico con custodia y restauración independientes, protección ante retrocesos, ejecución restringida, publicación y revocación de confianza y auditoría externa. Ante retroceso o pérdida común debe cerrarse la recuperación hasta conciliar evidencia independiente o retirar la época afectada. También conservan vigencia los controles de permisos, exposición, TLS, HTTPS, sesiones y respaldos de la preparación institucional.

**Costo adicional de la etapa: $0 CLP.** Se reutilizaron herramientas y capacidad local. No se contrataron servicios, se activó facturación ni se consultó Supabase. Se conservaron el código funcional, las migraciones y `backend/.env`. No se crearon datos permanentes de demostración. Los clústeres se detuvieron después de verificar su identidad. Preparar la demostración requiere autorización del propietario.
