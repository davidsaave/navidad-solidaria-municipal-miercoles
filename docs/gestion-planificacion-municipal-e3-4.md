# E3.4 · Gestión municipal y planificación de regalos

El documento municipal original y la matriz de E3.3 sitúan la estimación de demanda antes de la licitación y piden cantidades por territorio, Junta de Vecinos, edad y sexo. E3.4 incorpora esa planificación y sus pruebas en PostgreSQL desechable. Conserva las 35 migraciones de E3.3 y el código operativo de registro, validación, inventario y entrega. [Cotejo municipal y avance](matriz-cumplimiento-municipal-e3.md)

## Portal municipal

El Administrador abre **Dashboard**, **Estadísticas** o **Planificación de regalos**. Las tres vistas comparten filtros por campaña, año, territorio, tipo de organización, organización, punto, sexo, edad, validación, estado operativo y fechas. La navegación municipal conserva la selección aplicada. El cambio de ámbito limpia las selecciones dependientes. Las peticiones que quedan atrás se cancelan y el resultado se identifica por los filtros que lo originaron.

**Consultar inscripciones del filtro** abre el listado paginado de Validación municipal de E3.3 con la misma selección. La persona administradora puede agregar una búsqueda por nombre o código, consultar a la persona beneficiaria y abrir la revisión con sus decisiones. Se mantienen los accesos a inscripciones, asignaciones, entregas, solicitudes y reportes operativos. Los registros con datos históricos faltantes aparecen como Sin territorio, Sin organización, Sin rango o Sin informar conforme al campo disponible.

Los gráficos consultan las mismas agregaciones que las tablas. Los conteos aparecen también como texto accesible. Las series temporales usan el día civil de America/Santiago. El periodo de registro selecciona la cohorte. El periodo de entrega delimita los eventos de entrega mostrados en indicadores, tablas, gráficos y Excel. Consultar un periodo sin eventos no vuelve pendiente una entrega efectiva registrada fuera del periodo. La conciliación de toda la campaña usa sus entregas y saldos actuales.

## Indicadores e identidad

| Indicador | Definición |
| --- | --- |
| Inscripciones registradas | Filas de la cohorte, incluidas anuladas, duplicadas e históricas. |
| Beneficiarios únicos identificados | Identidades vigentes distintas, con las exclusiones de la demanda preliminar. Una coincidencia todavía no resuelta puede representar una persona repetida. |
| Demanda preliminar | Una unidad estimada por inscripción vigente de identidad principal. Excluye anuladas y duplicidad confirmada. Identifica por separado pendientes, observados, coincidencias e históricos. |
| Demanda validada o regalos requeridos validados | Inscripciones vigentes con validación aprobada, sin observación o coincidencia abierta y sin duplicidad confirmada. Una unidad por identidad y campaña. |
| Pendientes de revisión | Demanda preliminar menos demanda validada. Incluye históricos sin decisión y validados que tienen una coincidencia abierta. |
| Pendientes, observados, históricos, posibles duplicados, confirmados y anulados | Conteos de cada condición en la cohorte. Una fila puede cumplir condiciones de distintos ejes. Por ejemplo, Observado y Posible duplicado. |
| Validación y entrega | Porcentajes `100 × demanda validada / preliminar` y `100 × validados con entrega efectiva / validados`. Con denominador cero se muestra cero. |
| Regalos asignados | Unidades en asignaciones reservadas o entregadas de las inscripciones filtradas. |
| Regalos reservados | Unidades con asignación reservada al consultar. |
| Entregas efectivas y regalos entregados del periodo | Entregas vigentes del periodo y suma separada de sus unidades en `delivery_items`. Se usa `campaign_effective_awards` para excluir las entregas anuladas. |
| Inscripciones vigentes sin entrega | Demanda preliminar sin entrega efectiva en la campaña. |
| Demanda validada pendiente | Demanda validada menos validados que cuentan con entrega efectiva en la campaña. |

Se usa el vínculo canónico de E3.3 para excluir alias confirmados. La inscripción de la identidad principal aporta su organización y territorio. Los casos aún no resueltos quedan fuera de la demanda validada. Para agrupar territorio se usa el territorio de la organización registrada o el territorio consignado en el beneficiario. Las filas sin ninguno permanecen sin territorio. Los registros históricos sin decisión municipal aportan a la estimación preliminar si están vigentes. E3.4 conserva sus estados.

La matriz presenta preliminar, validada y por revisar por sexo y banda 0–3, 4–7 u 8–10. Los totales incluyen el grupo sin rango o sexo informado cuando corresponde. La edad usa la misma expresión SQL del reporte de inscripciones de E3.3 y sus referencias congeladas.

## Conciliación con existencias

| Medida | Fórmula o interpretación |
| --- | --- |
| Stock físico | Suma de las unidades en bodega central y en puntos. |
| Stock reservado | Suma de las reservas de inventario vigentes, incluidas las de otras campañas. |
| Stock disponible | `físico − reservado`. Se separan las unidades sin reserva que estén en juguetes o ubicaciones inactivos. |
| Reservas útiles | Como máximo una unidad por inscripción validada y pendiente, con asignación vigente y stock utilizable en el punto. |
| Reservas bloqueadas | Unidades de esta campaña retenidas en inscripciones que requieren revisión, tienen coincidencia abierta, fueron confirmadas como duplicadas o están anuladas. Las reservas de observados se muestran también como subconjunto. |
| Otras campañas | Reservas vigentes asociadas a inscripciones de otras campañas. Ya forman parte del stock reservado general. |
| Déficit y excedente globales | `máx(pendiente validada − reservas útiles − disponible utilizable, 0)` y `máx(reservas útiles + disponible utilizable − pendiente validada, 0)`. |
| Déficit por punto | La misma diferencia, para las inscripciones del filtro asignadas al punto y su propio stock disponible útil. La bodega y otros puntos se excluyen de la cobertura inmediata. |

Los saldos reflejan entregas y reversiones ya efectuadas. Una transferencia interna cambia la ubicación del saldo y conserva el total municipal. El déficit es una estimación por cantidad. El inventario actual carece de clasificación integral de juguetes por los grupos demográficos municipales, por lo que se conserva pendiente la cobertura específica por banda y sexo. El stock libre es compartido. Comparar distintas campañas por separado no implica que el saldo común cubra todas simultáneamente.

## API, exportación y consultas

- `GET /api/municipal-planning` devuelve la fotografía agregada. `POST /api/municipal-planning/export` genera XLSX con los mismos criterios, limitado a Administrador activo con `reports.view` y `campaigns.view`. La exportación tiene limitación de frecuencia y registra `planning.exported` con campaña, persona operadora y cantidad de filas.
- `GET /api/municipal-reviews?planning=1` aplica la misma cohorte en el listado paginado existente, con el permiso adicional de lectura municipal. Laravel valida roles y filtros. El endpoint anterior de dashboard global también queda restringido al Administrador. Los permisos de detalle de los reportes anteriores se mantienen.
- `MunicipalPlanning` usa CTE de inscripciones y coincidencias, saldos, asignaciones y entregas efectivas, con agregaciones `FILTER`, grupos y unión por identidad. Los filtros dinámicos usan bindings. Una sola sentencia PostgreSQL mantiene la lectura consistente durante cada fotografía. Se revisaron los índices existentes de campaña y estado, de asignación por inscripción, de coincidencia y de identidad efectiva. El listado de revisión conserva paginación y carga de relaciones.
- XLSX reutiliza `ReportExport`. Incluye campaña, año, fecha de generación, fechas de referencia, periodos, filtros, total, matriz y subtotales territoriales y organizacionales, más una fila de conciliación global. Las cadenas se escriben como texto de Excel. Se excluyen nombres de menores, RUT, firmas y fotografías. La exportación de planificación incluye todas las filas agregadas. La exportación detallada superior a 10.000 filas sigue en E3.6.

## Verificación

| Verificación | Resultado |
| --- | --- |
| Suite completa de PHPUnit | **151 pruebas y 2.002 aserciones** en PostgreSQL desechable. E3.3 tenía 148 pruebas y 1.900 aserciones. Se agregaron tres escenarios de agregación, permisos, XLSX y volumen. |
| Datos sintéticos con totales independientes | Nueve inscripciones de la campaña, siete preliminares, cuatro validadas, una entrega efectiva, tres validadas pendientes y déficit global de una unidad. Se cotejaron subtotales, alias, anulación, históricos, inventario y reservas, y el déficit por punto. |
| Transferencias y filtros | El servicio real de inventario trasladó una unidad de bodega al punto de destino. El stock físico municipal y déficit global conservaron sus totales. Se verificó la correspondencia del listado con el filtro combinado y el día civil de Chile al borde de medianoche. |
| Exportación y control de acceso | Se abrió el ZIP XLSX y se comprobó su XML, totales, filtro, auditoría y ausencia de fórmulas y datos personales. Encargado, Entregador y Coordinador histórico no accedieron a la planificación mediante HTTP directo. |
| Volumen preliminar | La prueba automatizada agregó 1.000 inscripciones, con 600 validadas y 400 por revisar. Se midieron otras 2.000 inscripciones sintéticas, con 1.200 validadas y 800 por revisar. Cinco lecturas dieron mediana de 105,14 ms. `EXPLAIN (ANALYZE, BUFFERS)` registró 103,624 ms de ejecución PostgreSQL. Cada fotografía usó una consulta y devolvió 9.309 bytes JSON. El pico del proceso PHP fue de 24 MiB. |
| Pint, Oxlint, TypeScript y build | Aprobados. El build produce un bloque separado para Planificación. |
| Chrome DevTools | Administrador, Encargado y Entregador autenticados en 1440×900, 768×1024 y 390×844. Se comprobaron matriz, filtro territorial, navegación a revisión y estadísticas conservando filtro, XLSX y denegación HTTP de los perfiles operativos. |

El ensayo de 2.000 registros empleó una campaña sintética y una organización en PostgreSQL local, con una distribución de sexo y tres bandas. Su resultado mide el servicio, sin red externa, y queda pendiente el ensayo integral de 13.500 registros y más organizaciones en E3.7.

## Archivos

- `backend/app/Http/Controllers/Api/MunicipalPlanningController.php`
- `backend/app/Http/Controllers/Api/MunicipalReviewController.php`
- `backend/app/Http/Controllers/Api/ReportingController.php`
- `backend/app/Services/CampaignReporting.php`
- `backend/app/Services/MunicipalPlanning.php`
- `backend/app/Support/ActivityEventCatalog.php`
- `backend/app/Support/MunicipalPlanningFilters.php`
- `backend/routes/api.php`
- `backend/tests/Feature/MunicipalPlanningTest.php`
- `backend/tests/Feature/ReportingTest.php`
- `docs/arquitectura.md`
- `docs/gestion-planificacion-municipal-e3-4.md`
- `docs/manual-tecnico.md`
- `docs/manual-usuario.md`
- `docs/matriz-cumplimiento-municipal-e3.md`
- `frontend/src/App.tsx`
- `frontend/src/campaign/MunicipalReviewPage.tsx`
- `frontend/src/reporting/MunicipalPlanningPage.tsx`

## Propuesta E3.5

Reusar las constancias y el flujo de captura de firma. Avanzar con un identificador QR opaco que resuelva la inscripción en Laravel y aplique el punto asignado, la vigencia, la validación y la unicidad de entrega de E3.3. Mantener la búsqueda manual como parte del flujo confirmado. Verificar cámara, firma y accesibilidad con datos sintéticos. Presentar la propuesta de persistencia o dependencias si su incorporación resulta necesaria. La rendición formal y la exportación detallada de alto volumen corresponden a E3.6.
