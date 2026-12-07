# E1 — Simplificación funcional

## E1.1 — Diagnóstico inicial

El alcance E1 conserva campañas, beneficiarios, solicitudes, juguetes y entregas. El proyecto objetivo está en Documents. Git identifica una rama inicial sin commits, por lo que la comparación debe usar el respaldo local y los paquetes históricos. Existe un respaldo preliminar de frontend y backend en entrega-e1/respaldo-fuente. Antes de editar, debe comprobarse su cobertura y respaldarse también la documentación afectada.

D6.1 documenta el rediseño institucional y el portal separado. El cierre de D6.2 registra 134 pruebas y 1.893 aserciones, con alta mediante contraseña y confirmación, hash, aprobación individual y activación separada. Esas cifras corresponden al cierre histórico.

| Bloque | Puntos de intervención |
| --- | --- |
| Abastecimiento | ToyCatalogPage, InventoryPage, inventoryApi, ToyCatalogController, InventoryController, InventoryService, rutas y permisos de catálogo y compras |
| Entregas | DeliveriesPage, DeliveryPreparationPage, DeliveryWorkflowController, DeliveryService, DeliveryEvidenceService y DeliveryVoidController |
| Solicitudes y campañas | rejectionRequests, RegistrationPortal, CampaignPages, RegistrationRejectionController y RegistrationRejectionService |
| Roles y portales | AdminUsersPage, RolePermissionsPage, autenticación, rutas, PermissionCatalog y administración institucional |
| Navegación e indicadores | App, ReportingPages, ReportingController, CampaignReporting y ReportExport |

### Transición de inventario

Las migraciones definen toys.toy_category_id como obligatorio, SKU único y saldos con punto de entrega obligatorio y unicidad por juguete y punto. InventoryService bloquea los saldos durante operaciones concurrentes. Se propone permitir una categoría nula en altas nuevas, conservando la clave foránea y los valores históricos. Se propone un depósito central explícito y un flujo auditado de distribución posterior. La representación y el destino del inventario requieren aprobación antes de habilitar el alta con cantidad. La creación y el movimiento de entrada deberán compartir una transacción. Las reservas y entregas seguirán consumiendo existencias del punto correspondiente.

Las categorías, proveedores, compras, recepciones, movimientos y autorizaciones anteriores conservan sus relaciones. La transición debe retirar rutas operativas y referencias visibles, mantener la auditoría histórica y verificar el bloqueo HTTP con cuentas sintéticas. Los reportes operativos deben conservar beneficiarios, solicitudes, juguetes y entregas.

### Entregas, alcance y cuentas

El controlador exige una firma de imagen, admite foto opcional y dispone de un flujo por apoderado. La cola admite un filtro por punto solicitado por el cliente. Ese filtro por sí solo no acredita autorización territorial. Se propone una asignación explícita por funcionario y punto, aplicada en la cola, consulta, confirmación, historial y evidencias. Su aprobación es necesaria para habilitar la operación territorial de Entregador. La anulación y reversión deben conservar sus controles administrativos.

Las altas deberán restringirse a Administrador, Encargado y Entregador. El inventario de cuentas Coordinador requiere una fuente autorizada. Puede presentarse como recuento e identificadores internos, dejando cualquier transición de cuenta sujeta a aprobación. La resolución de una solicitud debe conservar su separación de la anulación efectiva de la inscripción.

### Validación pendiente

Se revisaron archivos fuente y migraciones. La validación funcional queda pendiente en PostgreSQL desechable con conexión efectiva verificada, seguida de PHPUnit, Chrome, Pint, Oxlint, TypeScript y build. Las pruebas deberán cubrir concurrencia, asignación territorial, privacidad de evidencias, activación individual, rutas retiradas e integridad histórica. La entrega ZIP y sus verificaciones corresponden al cierre de E1.


### Estado comprobado del código actual

La revisión encontró trabajo previo de E1. Las rutas de categorías, proveedores, compras y autorizaciones de terceros ya no figuran en routes/api.php. El controlador de reportes restringe consulta y exportación al catálogo operativo. Solicitudes ya tiene vistas de pendientes, aceptadas y rechazadas. El formulario de campañas ya omite Descripción. El alta valida un rol operativo y la pantalla de entregas dibuja la firma y enlaza a Entregas completadas. Estas comprobaciones fueron estáticas. Debe comprobarse también la edición de roles, cuyos validadores todavía incluyen el catálogo histórico, y el alcance efectivo de Entregador, cuyo filtro vigente no acredita aislamiento por punto.

Oxlint, TypeScript sin emisión, Laravel Pint en modo de comprobación y la revisión de sintaxis de routes/api.php finalizaron correctamente. Vite compiló el frontend en una carpeta temporal fuera del proyecto. El aviso de Vite se refirió a que no vaciaría esa carpeta. La comparación de rutas confirma que el respaldo preliminar cubre partes del código y requiere ampliación antes de próximos cambios. PHPUnit y Chrome quedan pendientes, al igual que la verificación de inventario y cuentas con una instancia PostgreSQL desechable autorizada.

## Implementación y validación

### Inventario y entregas

- El alta de juguetes recibe nombre, SKU y cantidad. El SKU único se protege en PostgreSQL. Una colisión muestra el registro existente para reponer de forma explícita. Las altas y las reposiciones ingresan a Bodega central.
- El saldo central es la fila del juguete sin punto de entrega. El índice parcial garantiza un solo saldo central por juguete. Una restricción impide reservas en la bodega. La distribución autorizada por Administrador bloquea los saldos y registra un ajuste de salida y otro de entrada vinculados por una referencia común.
- La disponibilidad es el físico menos el reservado. Los juguetes sin unidades disponibles se mantienen en pantalla. Los reportes de inventario y movimientos identifican la bodega.
- Laravel limita la cola, la consulta, la confirmación, el historial y las evidencias del Entregador a su punto. La transacción de confirmación vuelve a verificar el punto. El apoderado registrado firma y la fotografía es opcional. La operación descuenta existencias, consume la reserva, emite comprobante, registra auditoría y pasa a Entregas completadas.
- La anulación administrativa mantiene el segundo aprobador y revierte inventario. La resolución de solicitudes conserva el estado separado de la inscripción. Categorías, proveedores, compras, costos y autorizaciones de terceros quedan fuera de las rutas operativas.

### Roles y activación

| Rol | Operación vigente |
| --- | --- |
| Administrador | Campañas, sectores, puntos, abastecimiento, beneficiarios, asignaciones, solicitudes, entregas, usuarios, auditoría y reportes operativos. |
| Encargado | Registrar beneficiarios y apoderados, consultar inscripciones propias y solicitar revisión. |
| Entregador | Consultar, confirmar y revisar entregas de su punto, con acceso a comprobantes y evidencias del mismo punto. |

El alta exige nombre, correo, contraseña, confirmación y un rol. Al seleccionar Entregador exige un punto activo. La aprobación y activación individual se mantienen separadas. El cambio de punto de una cuenta Entregador es una operación administrativa y auditada. Una cuenta Entregador histórica sin asignación carece de alcance operativo hasta que una persona administradora la asigne.

### Transición y conservación

Las dos migraciones E1 se aplicaron en PostgreSQL 17 desechable. Permiten juguetes sin categoría, incorporan Bodega central y agregan la clave foránea de punto en usuarios. Mantienen las relaciones comerciales e históricas existentes. La bodega se inicializa con el primer ingreso y las existencias históricas de los puntos conservan su ubicación. Una reversión del esquema con datos E1 requiere una transición aprobada que preserve saldos y asignaciones.

El respaldo local de validación de la demostración, del 28 de noviembre de 2026 a las 20:49, contiene tres asignaciones Coordinador con identificadores internos 3, 4 y 11. El inventario leyó únicamente roles y asignaciones del respaldo. El clúster persistente de demostración estaba detenido. El inventario representa ese respaldo, sin modificar cuentas.

### Verificaciones

| Verificación | Resultado observado |
| --- | --- |
| PostgreSQL desechable | Identidad efectiva de Laravel y del servidor confirmada en 127.0.0.1. Las dos migraciones E1 se aplicaron en las bases independientes de PHPUnit y Chrome. |
| PHPUnit completo | 137 pruebas y 1.666 aserciones aprobadas, con Sodium habilitado en la invocación. |
| HTTP de punta a punta | Alta, entrada a bodega, distribución, portal del Encargado, asignación, entrega con firma y fotografía, actualización de inventario e historial completado. La prueba territorial confirma también entrega sin foto, rechazo de cruces de punto y acceso privado. |
| Concurrencia | Dos entradas simultáneas conservaron ambas unidades. Dos distribuciones simultáneas sobre una unidad permitieron una sola salida. Dos confirmaciones concurrentes dejaron una sola entrega y un solo descuento. La suite completa incluye las pruebas de concurrencia del repositorio. |
| Rutas retiradas | Las pruebas HTTP verificaron el bloqueo de categorías, proveedores, compras, costos y autorizaciones de terceros. También se verificó que el flujo de confirmación rechaza un tercero histórico. |
| Chrome | Administrador en escritorio con alta de juguete, Encargado en tablet con sus tres acciones y Entregador en móvil con pendientes e historial de su punto. Las capturas contienen datos sintéticos. |
| Pint, Oxlint, TypeScript y build | Aprobados. Vite generó el build en una carpeta temporal. |
| Plataforma local | Composer aprobó los requisitos de las dependencias ya instaladas. La comprobación de arranque usó dependencias existentes y una base nueva desechable. |

Las pruebas C2, C3 y C4 que esperaban altas, ediciones y recepciones de módulos retirados pasaron a comprobar bloqueo HTTP, integridad de saldos y conservación histórica. Las pruebas de permisos se ajustaron al portal del Encargado, al alcance territorial y a las tres opciones del alta. Las pruebas de cifrado, vencimiento histórico, activación, último administrador, evidencia privada y reversión mantienen la cobertura en sus capas correspondientes. Los ensayos de Chrome se centraron en los flujos operativos E1.

Capturas [Administrador en escritorio](capturas/e1/administrador-escritorio.png), [Encargado en tablet](capturas/e1/encargado-tablet.png) y [Entregador en móvil](capturas/e1/entregador-movil.png).

### Pendientes de transición

El ensayo E1 usó únicamente PostgreSQL desechable. La demostración persistente, el despliegue y las asignaciones de cuentas históricas requieren sus propias autorizaciones. La instalación se comprobó con las dependencias disponibles y los manuales E1 se entregan en Markdown. Los paquetes anteriores conservan la documentación de sus versiones.

### Archivos afectados

- `AGENTS.md`
- `backend/app/Http/Controllers/Api/DeliveryWorkflowController.php`
- `backend/app/Http/Controllers/Api/ToyCatalogController.php`
- `backend/app/Http/Controllers/Api/UserController.php`
- `backend/app/Http/Resources/UserResource.php`
- `backend/app/Models/User.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Services/AdminUserManager.php`
- `backend/app/Services/CampaignReporting.php`
- `backend/app/Services/DeliveryEvidenceService.php`
- `backend/app/Services/DeliveryService.php`
- `backend/app/Services/InventoryService.php`
- `backend/app/Support/ActivityEventCatalog.php`
- `backend/database/migrations/2026_11_29_000001_allow_central_inventory_and_uncategorized_toys.php`
- `backend/database/migrations/2026_11_29_000002_assign_deliverers_to_delivery_points.php`
- `backend/routes/api.php`
- `backend/tests/Feature/CampaignManagementTest.php`
- `backend/tests/Feature/DeliveryWorkflowIntegrationTest.php`
- `backend/tests/Feature/IndividualActivationTest.php`
- `backend/tests/Feature/InventoryApiTest.php`
- `backend/tests/Feature/InventoryServiceTest.php`
- `backend/tests/Feature/PostgresConcurrencyTest.php`
- `backend/tests/Feature/PurchaseApiTest.php`
- `backend/tests/Feature/RegistrationRejectionTest.php`
- `backend/tests/Feature/ReportingTest.php`
- `backend/tests/Feature/UserAdministrationTest.php`
- `backend/tests/Support/postgres_concurrency_worker.php`
- `docs/arquitectura.md`
- `docs/capturas/e1/administrador-escritorio.png`
- `docs/capturas/e1/encargado-tablet.png`
- `docs/capturas/e1/entregador-movil.png`
- `docs/guia-instalacion.md`
- `docs/manual-seguridad-mantenimiento.md`
- `docs/manual-tecnico.md`
- `docs/manual-usuario.md`
- `docs/simplificacion-funcional-e1.md`
- `frontend/src/admin/AdminUsersPage.tsx`
- `frontend/src/App.tsx`
- `frontend/src/delivery/DeliveriesPage.tsx`
- `frontend/src/inventory/OperationalStockPage.tsx`
- `frontend/src/reporting/ReportingPages.tsx`
- `frontend/tests/e1-browser.mjs`
- `README.md`
