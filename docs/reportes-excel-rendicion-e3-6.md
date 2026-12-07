# E3.6 · Excel de gran volumen y rendición municipal

La opción **Rendición municipal** del Administrador reutiliza los filtros, la clasificación y los indicadores de planificación de E3.4. La vista previa agrega conciliación de saldos, advertencias y anulaciones. La descarga documenta la campaña y su corte. Las operaciones de rendición consultan la campaña sin modificar su estado.

## API y permisos

| Método y ruta | Contrato |
| --- | --- |
| GET /api/municipal-accountability | Campaña obligatoria y filtros de planificación autorizados. Devuelve el resumen, los desgloses, la conciliación y las advertencias. |
| POST /api/municipal-accountability/export | Descarga el XLSX consolidado con el mismo ámbito. |
| POST /api/reports/{report}/export | Conserva CSV y XLSX. El detalle XLSX permite superar 10.000 filas. CSV mantiene su límite explícito de 10.000 filas y ofrece el XLSX para volúmenes mayores. |

Las exportaciones globales requieren Administrador activo y los permisos de reporte correspondientes. La rendición exige además lectura de campañas e inscripciones, acceso de inventario y permiso de consulta de comprobantes. El middleware de activación incluye aprobaciones vigentes. Las rutas usan Sanctum y límites de frecuencia. El backend valida filtros y campaña aun cuando la solicitud llegue directamente. En XLSX se auditan usuario, campaña, tipo, filtros permitidos, resultado de generación y filas cuando corresponde. La generación exitosa indica que el archivo quedó listo, aunque una desconexión todavía puede impedir que la persona lo reciba.

## Generación del libro

El límite anterior se aplicaba a una consulta que materializaba hasta 10.001 filas y después construía la proyección, la hoja y el ZIP en memoria. El XLSX detallado y la rendición iteran en bloques de 500 por clave estable. XMLWriter escribe cada hoja a disco y ZipArchive la incorpora al libro. Se reutiliza la codificación de celdas del servicio original. La fecha se guarda como tipo Excel y los valores textuales conservan su contenido sin convertirse en fórmulas. Las hojas tienen encabezado diferenciado, anchos y autofiltro. Los libros carecen de macros, relaciones externas y enlaces públicos.

PostgreSQL ejecuta las consultas del libro dentro de una transacción de solo lectura con aislamiento **REPEATABLE READ**. Las escrituras concurrentes pueden continuar y el libro conserva la instantánea inicial. La consulta tiene un límite de 30 segundos y la iteración un presupuesto de 90 segundos. Superar la capacidad de una hoja devuelve un error explícito. Los filtros temporales permiten solicitar intervalos consecutivos para dividir una extracción de mayor volumen.

El XLSX usa archivos temporales del usuario del proceso y un bloqueo local de generación por instancia. La respuesta transmite el libro completo a partir de un recurso temporal cerrado al fin del envío. Los errores liberan el bloqueo y los temporales. No se publican rutas reutilizables. Los informes de planificación agregada y CSV mantienen sus mecanismos previos.

## Hojas y privacidad

Resumen general, Beneficiarios, Territorios, Organizaciones, Edad y sexo, Entregas efectivas, Entregas pendientes, Anulaciones, Inventario, Conciliación, Saldos por ubicación, Movimientos, Validaciones, Series temporales y Metodología.

La trazabilidad usa el código de inscripción y el identificador del comprobante. Se excluyen nombres de menores, RUT, domicilios, firmas, fotos, contenidos QR y credenciales. Las evidencias se consultan mediante sus controles privados existentes. Los valores de texto se guardan como cadenas explícitas incluso si contienen caracteres de fórmula.

## Conciliación

- El saldo de apertura se obtiene del saldo posterior al primer movimiento registrado menos su delta. Si un saldo carece de movimientos, la apertura y las diferencias contra el libro quedan vacías y el resumen señala historial insuficiente. La apertura inferida permite comprobar el tramo registrado con los datos que existen.
- El saldo esperado es la apertura más la suma de los deltas de la magnitud correspondiente. El físico y el reservado se concilian independientemente. El disponible es el físico registrado menos el reservado registrado.
- La diferencia es el saldo registrado menos el esperado. Una segunda comprobación compara lo reservado con las asignaciones activas. También se señalan saltos entre saldos del historial, valores incompatibles y movimientos de entrega, reversión, reserva o recepción sin su vínculo esperado.
- Las recepciones aplican su delta físico. Las entradas a bodega y distribuciones se expresan como ajustes en el modelo actual, con sus respectivas marcas operativas. La distribución registra la salida de bodega y la entrada al punto. Su efecto global es cero. Las anulaciones se presentan por la fecha de anulación. La reversión aporta los deltas de su movimiento una sola vez.
- Los saldos son globales al corte y compartidos entre campañas. El libro separa reservas bloqueadas y reservas de otras campañas. Los filtros de las inscripciones y de los eventos de entrega delimitan la cohorte y las hojas de entregas. El inventario conserva el alcance global para comprobar sus subtotales.
- Se mantiene la distinción entre inscripciones, identidades canónicas, demanda validada y entrega efectiva. La hoja de pendientes corresponde a la demanda validada sin entrega efectiva. Los históricos sin datos se muestran como tales. Las series municipales usan el día civil de America/Santiago y la evolución efectiva excluye entregas anuladas.
- La rendición señala entregas sin asignación efectiva, comprobante o firma registrada mediante la presencia de sus elementos de trazabilidad. Las alertas requieren revisión de los registros fuente. El catálogo actual permite estimar cobertura por cantidad y carece de compatibilidad plenamente acreditada por edad y sexo.

## Preparación futura para Render

El runtime debe disponer de PHP con XMLWriter, ZIP, PDO PostgreSQL y GD con JPEG, PNG y WebP. Dimensionar memoria por proceso y espacio temporal para los XML sin comprimir y el ZIP. Mantener los plazos de PHP, proxy y cliente consistentes con el límite de generación. Configurar sesiones, CSRF, orígenes y cookies para HTTPS y verificar la conexión PostgreSQL efectiva. Conservar los límites de E3.5 de 5 MB por evidencia y 24 megapíxeles en fotografías. El disco ordinario de Render es efímero y los XLSX son descargas de una sola solicitud. La persistencia privada de firmas y fotografías requiere su propia solución institucional. [Servicios web y TLS](https://render.com/docs/web-services) · [Sistema de archivos y discos](https://render.com/docs/disks)

## Verificación y cumplimiento

**156 pruebas y 2.197 aserciones** aprobadas en PostgreSQL 17 desechable con PHP 8.4.27 y las 35 migraciones existentes. La regresión incluye las pruebas previas de QR, firma, fotografía y entrega, y la nueva prueba que confirmó una escritura por otra conexión mientras la transacción de exportación conservaba su instantánea.

La prueba de detalle comparó los identificadores y el orden de cada XLSX con la consulta de referencia. Leyó ZIP y XML con PharData y SimpleXML y volvió a comprobar las muestras con el lector ZIP de .NET. Verificó número de filas, metadatos, fechas como celdas numéricas, hojas y ausencia de fórmulas. El libro de rendición de 13.500 registros tiene 15 hojas. La conciliación sintética comprobó campaña vacía, entrada y distribución, reserva y diferencia deliberada sin corrección del saldo. La prueba de fallo verificó la eliminación del ZIP provisional y la liberación del bloqueo.

Pint, Oxlint, TypeScript y build pasaron. Chrome real descargó el XLSX desde React y comprobó el acceso de Administrador y el rechazo de Encargado y Entregador en 1440 × 900, 768 × 1024 y 390 × 844. Vite mantiene el aviso de tamaño del bloque principal.

### Métricas del XLSX detallado

| Filas | Milisegundos | Bytes XLSX | Consultas | Pico PHP del proceso (MiB) |
| ---: | ---: | ---: | ---: | ---: |
| 0 | 29,1 | 2.690 | 4 | 94 |
| 1 | 34,7 | 2.781 | 4 | 94 |
| 9999 | 1.156,8 | 284.932 | 23 | 94 |
| 10000 | 1.157,4 | 284.962 | 24 | 100 |
| 10001 | 1.167,9 | 284.998 | 24 | 100 |
| 13500 | 1.798,9 | 384.412 | 31 | 100 |

La medición de memoria incluye el proceso PHPUnit y el búfer del cliente de prueba. El tamaño XML sin comprimir orienta la capacidad temporal. Para 13.500 filas, el detalle generó 7.399.469 bytes de XML y la rendición 9.622.239. La rendición demoró 6.862,5 ms en la prueba y su archivo pesó 475.092 bytes. El máximo de disco en tiempo real y la limpieza ante interrupción abrupta quedan para E3.7.

[Detalle de 13.500 registros](evidencias/e3-6/volumen-13500.xlsx) · [Rendición de 13.500 registros](evidencias/e3-6/rendicion-13500.xlsx) · [Rendición con diferencia sintética](evidencias/e3-6/rendicion-sintetica.xlsx) · [Métricas](evidencias/e3-6/metricas-volumen.jsonl)

**M52 y M53 quedan verificados en entorno desechable.** La cobertura funcional municipal es **53 de 53 (100 %)**. La revisión física, el formato institucional de rendición, la aceptación municipal y las condiciones de producción quedan pendientes de sus respectivas validaciones. La matriz conserva sus 532 criterios de auditoría.

## Archivos afectados

- Laravel, ReportExport, MunicipalWorkbook, MunicipalAccountability, MunicipalPlanning, ReportingController, MunicipalAccountabilityController, ActivityEventCatalog y rutas API.
- React, App.tsx y MunicipalPlanningPage.tsx.
- Pruebas, ReportingTest y PostgresConcurrencyTest.
- Documentación, este informe, matriz E3, manual-usuario.md, manual-tecnico.md, pruebas.md, manual-seguridad-mantenimiento.md y preparacion-produccion-d3.md.

## Propuesta E3.7

Ejecutar una prueba integral con 13.500 beneficiarios sintéticos y operaciones concurrentes de inscripción, revisión, asignación, entrega y exportación. Medir latencias por operación, memoria por proceso, espacio temporal, conexiones, esperas y tiempos de recuperación. Revisar permisos directos, snapshots, límites, trazabilidad de inconsistencias, expiración de sesiones, restauración privada, lectores físicos y regresión de los tres perfiles. Definir umbrales de aceptación y evidencias antes de considerar la instalación institucional.
