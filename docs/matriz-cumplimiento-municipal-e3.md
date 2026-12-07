# Matriz de cumplimiento municipal E3.1

Evaluación del encargo E3 del 1 de diciembre de 2026 sobre el proyecto principal de `Documents`. La fuente disponible es el encargo transcrito por el solicitante. El documento municipal original queda pendiente de cotejo.

## Resultados

| Clasificación | Criterios |
| --- | ---: |
| Cumple | 33 |
| Cumple parcialmente | 294 |
| No cumple | 51 |
| No verificado | 135 |
| Requiere decisión funcional | 10 |
| Requiere infraestructura externa | 9 |
| Total | 532 |

Cumplimiento verificable de los criterios registrados **33/532 (6,2 %)**. El denominador incluye controles del trabajo, pruebas y entregas futuras además de funciones municipales. De los 532 criterios, 205 quedan pendientes, además de los 294 parciales. La proporción mide evidencia en E3.1. Las pruebas anotadas en las fichas son cobertura localizada; el informe identifica cuáles se volvieron a ejecutar.

## Fichas de evidencia

Cada fila de requisitos referencia una ficha que contiene el archivo y la línea, las entidades, rutas, pantallas, permisos y pruebas asociadas. Los nombres de pruebas corresponden a `backend/tests/Feature` salvo `RutProtectionServiceTest`, que está en `backend/tests/Unit`. Las rutas con barra inicial usan el prefijo API indicado.

| Ficha | Área | Código | Modelo o tabla | Endpoint | Pantalla | Permisos | Pruebas |
| --- | --- | --- | --- | --- | --- | --- | --- |
| A | Acceso y usuarios | `backend/routes/api.php:24–64`, `backend/app/Http/Controllers/Api/UserController.php:54–199` | users, roles, permissions, sessions, user_activation_approvals | /api/login, /api/logout, /api/me, /api/users | Acceso, Usuarios y Continuidad | Sanctum, active, users.*, permissions.manage | AuthTest:23–101, UserAdministrationTest:35–234, IndividualActivationTest y AdministrativeContinuityTest |
| T | Territorio y selector | `backend/routes/api.php:77–96`, `backend/app/Http/Controllers/Api/DeliveryPointController.php:19–44`, `frontend/src/campaign/CampaignPages.tsx:208–217`, `frontend/src/campaign/RegistrationPortal.tsx:162–199` | sectors, delivery_points, delivery_schedules | GET /api/sectors, /api/delivery-points, /api/portal/registration-options | Sectores y puntos, Inscripciones, Portal | sectors.*, delivery_points.*, portal.access | CampaignManagementTest:99,222,392,468 |
| O | Organizaciones | `backend/app/Http/Controllers/Api/CampaignRegistrationController.php:62–93,159–166`, `backend/app/Http/Controllers/Api/UserController.php:177`, inventario de migraciones y rutas | sectors, delivery_points, users, children, campaign_registrations; entidad organizacional no localizada | /api/users/{user}/delivery-point, /api/portal/registrations | Usuarios, Inscripciones, Portal | Ámbitos actuales por autor o punto; ámbito organizacional pendiente | CampaignManagementTest:222,392 y DeliveryWorkflowIntegrationTest:140 cubren ámbitos existentes |
| R | Inscripción y edad | `backend/app/Http/Controllers/Api/CampaignRegistrationController.php:25–155,231–249`, `backend/app/Services/CampaignRegistrationService.php:22–64`, `backend/app/Models/CampaignRegistration.php:28–33` | children, guardians, child_guardians, campaign_registrations | /api/campaign-registrations, /api/portal/registrations | Inscripciones, Portal | registrations.general.*, campaign_registrations.create | CampaignManagementTest:121–206,392–420; RutProtectionServiceTest |
| V | Duplicidad y solicitudes | `backend/app/Services/ChildRegistrationService.php:49–160`, `backend/app/Http/Controllers/Api/CampaignRegistrationController.php:97–155`, `backend/routes/api.php:98–123` | children, campaign_registrations, registration_rejection_requests | /api/children/possible-duplicates, /api/registration-rejections, /api/portal/rejections | Inscripciones, Solicitudes, Portal | children.create, campaign_registrations.rejection.*; portal por autor | CampaignManagementTest:159–206, RegistrationRejectionTest, RutProtectionServiceTest |
| C | Campañas y programación | `backend/routes/api.php:66–95`, `backend/app/Http/Controllers/Api/DeliveryPointController.php:131–176`, `backend/app/Models/DeliverySchedule.php:23`, `backend/app/Models/CampaignRegistration.php:51–60`, `frontend/src/campaign/CampaignPages.tsx:182–190` | campaigns, delivery_points, delivery_schedules | /api/campaigns, /api/delivery-points, /schedule-impact | Campañas, Sectores y puntos, Constancia | campaigns.*, delivery_points.* | CampaignManagementTest:77,468; evidencias E1.3.1 y E2.1 |
| I | Inventario | `backend/routes/api.php:126–143`, `frontend/src/inventory/OperationalStockPage.tsx:18–80` | toys, inventory_balances, inventory_movements, toy_assignments | /api/toys, /replenishments, /distributions, /api/inventory/*, /assignments | Juguetes, Inventario, Preparar entregas | inventory.manage; asignación exige registrations.general.view | InventoryApiTest:32–128, InventoryServiceTest, PostgresConcurrencyTest:146–197 |
| D | Entrega y evidencia | `backend/routes/api.php:145–158`, `backend/app/Http/Controllers/Api/DeliveryWorkflowController.php:24–145`, `backend/app/Services/DeliveryService.php:39–173`, `backend/app/Services/DeliveryEvidenceService.php:60–107`, `frontend/src/delivery/DeliveriesPage.tsx:76–152,217–237` | deliveries, delivery_items, toy_assignments, inventory_balances, delivery_receipts, delivery_evidence | /api/deliveries/lookup, /pending, /receipt, /evidence, /api/campaign-registrations/{registration}/deliveries | Consultar inscripción, Pendientes, Completadas, Comprobante | deliveries.register, permisos por recurso y punto | DeliveryWorkflowIntegrationTest:92–520, PostgresConcurrencyTest:146–223; evidencias E1.3.1 y E1.3.2 |
| Q | QR | `frontend/src/campaign/CampaignPages.tsx:283`, `frontend/src/delivery/DeliveriesPage.tsx:76–85`; plantilla de constancia y rutas de entrega | campaign_registrations.code | /api/deliveries/lookup | Inscripciones y Entregas | deliveries.register y ámbito de punto | DeliveryWorkflowIntegrationTest para búsqueda y entrega; QR específico pendiente |
| P | Planificación, consultas y reportes | `backend/app/Services/CampaignReporting.php:63–229`, `backend/app/Http/Controllers/Api/ReportingController.php:17–101`, `backend/app/Services/ReportExport.php:35–116`, `frontend/src/reporting/ReportingPages.tsx:227–292` | campaign_registrations, children, inventory_balances, inventory_movements, deliveries, toy_assignments | /api/dashboard, /api/reports, /api/reports/{report}/export | Panel y Reportes | reports.view más permisos por reporte | ReportingTest:73–294; inventario y entregas integrados |
| B | Base de datos y seguridad | `backend/routes/api.php:24–158`, `backend/app/Services/CampaignRegistrationService.php:22–64`, `backend/app/Services/DeliveryService.php:54–127`, `backend/app/Services/DeliveryEvidenceService.php:60–107` | 33 archivos de migración; tablas de servicio enumeradas en módulos | API REST JSON | Pantallas operativas según permisos | auth:sanctum, active, permisos y controles por recurso | PersonalDataAndAuditIntegrationTest, PostgresConcurrencyTest, AdministrativeContinuityTest, RutProtectionServiceTest |
| S | Demostración y persistencia | `scripts/demo/Start.ps1:3–47`, `scripts/demo/Stop.ps1:3–21`, `scripts/demo/Account.ps1:4–19`, `scripts/demo/Common.ps1:35–75` | Clúster de demostración, procesos, perfil y cuentas protegidas | 127.0.0.1:8015/up; 127.0.0.1:5175/login | Acceso demo | Identidad de clúster, PID/ejecutable/hora de inicio, protección local de cuentas | E2.1 documenta reinicio; E3.1 verificó respuestas HTTP sin reiniciar |
| X | Pruebas e infraestructura | `backend/phpunit.disposable.xml`, `backend/tests/Support/disposable_bootstrap.php:5–46`, `frontend/package.json:6–9`, `docs/actualizacion-persistente-e2-1.md:24–34` | Clúster desechable independiente; PostgreSQL remoto futuro | /up para salud Laravel | Aplicación completa | Separación de identidad y entorno | E3.1 ejecutó comprobaciones estáticas y PHPUnit unitario; pruebas históricas indicadas en el informe |
| G | Alcance y entrega | `AGENTS.md`, `README.md` y `docs/actualizacion-persistente-e2-1.md` | Según requisito | Según requisito | Según requisito | Autorización por módulo y aprobación consolidada | Verificaciones E3.1 detalladas en el informe |

## Requisitos y acciones

### 1. Contexto del proyecto

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 1.01 | Verificar el estado real del proyecto antes de intervenir, incluyendo cualquier corrección posterior de E2.2. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 1.02 | Leer AGENTS.md, README.md, documentación, migraciones, modelos, controladores, servicios, rutas, permisos, componentes React y pruebas existentes. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 2. Objetivo municipal

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 2.01 | 0 a 3 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 2.02 | 4 a 7 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 2.03 | 8 a 10 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 2.04 | Uso de planillas de papel. | Cumple parcialmente | R | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.05 | Traspaso manual de información a Excel. | Cumple parcialmente | P | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.06 | Retrasos en la recepción de registros. | Cumple parcialmente | R | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.07 | Duplicidad de beneficiarios entre organizaciones. | Cumple parcialmente | R | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.08 | Falta de validación de datos. | Cumple parcialmente | R | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.09 | Entregas sin firma o recepción conforme. | Cumple parcialmente | R | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |
| 2.10 | Falta de información exacta para Contraloría. | Cumple parcialmente | P | El flujo digital cubre parte del objetivo. Validar cobertura municipal, trazabilidad y cifras con datos sintéticos. |

### 3. Auditoría inicial obligatoria

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 3.01 | Construir una matriz de cumplimiento individual para todos los requisitos de este prompt. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.02 | Evidencia encontrada. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.03 | Archivo y línea de código. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.04 | Modelo o tabla relacionada. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.05 | Endpoint. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.06 | Pantalla correspondiente. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.07 | Permisos. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.08 | Pruebas existentes. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.09 | Deficiencias. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.10 | Corrección necesaria. | Cumple | G | La matriz E3.1 incluye este campo mediante fichas de evidencia y filas individuales. |
| 3.11 | No considerar un requisito cumplido únicamente porque existe una tabla, una pantalla o un botón. Comprobar su funcionamiento completo. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 3.12 | No reconstruir funcionalidades que ya estén correctamente implementadas. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 4. Módulo 1 — Usuarios y acceso

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 4.01 | Inicio y cierre de sesión. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.02 | Perfiles correspondientes a Municipalidad y Juntas de Vecinos. | Requiere decisión funcional | O | Aprobar el modelo de organizaciones, pertenencias y vigencias antes de migrar. Mantener registros históricos sin adscripción confirmada. |
| 4.03 | Control de acceso mediante roles y permisos. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.04 | Asociación de usuarios con territorios y JJVV. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 4.05 | Restricciones por organización y punto de entrega. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 4.06 | Gestión de usuarios por el Administrador. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.07 | Creación de usuarios con contraseña y confirmación. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.08 | Activación y aprobación individual. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.09 | Eliminación lógica de usuarios. | Cumple parcialmente | A | DELETE delega la retirada. UserAdministrationTest:205 verifica conservación de historial y bloqueo. Confirmar si la baja cumple la definición municipal. |
| 4.10 | Protección del último Administrador habilitado. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.11 | Invalidación de sesiones cuando corresponda. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.12 | Auditoría de modificaciones. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.13 | Conservar los tres roles actuales. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.14 | Gestión municipal completa. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.15 | Usuarios. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.16 | Territorios. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.17 | Organizaciones. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.18 | Campañas. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.19 | Beneficiarios. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.20 | Validaciones. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.21 | Abastecimiento. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.22 | Distribución. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.23 | Entregas. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.24 | Estadísticas. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.25 | Reportes. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.26 | Rendición. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.27 | Registro de beneficiarios. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.28 | Registro de adultos responsables. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.29 | Consulta de estados. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.30 | Solicitudes de corrección o rechazo. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.31 | Acceso limitado a su ámbito autorizado. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.32 | Consulta de beneficiarios autorizados. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.33 | Entregas pendientes. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.34 | Entregas completadas. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.35 | Confirmación de entrega. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.36 | Firma electrónica. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.37 | Fotografía opcional. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.38 | Acceso limitado a su punto asignado. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 4.39 | Determinar si los perfiles municipales y JJVV pueden representarse mediante asociaciones organizacionales sin agregar roles innecesarios. | Requiere decisión funcional | O | Aprobar el modelo de organizaciones, pertenencias y vigencias antes de migrar. Mantener registros históricos sin adscripción confirmada. |
| 4.40 | No modificar automáticamente los roles, permisos ni asociaciones de usuarios existentes. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |

### 5. Módulo 2 — Territorios y Juntas de Vecinos

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 5.01 | Comprobar que el sistema pueda representar los siete territorios municipales y sus respectivas organizaciones. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.02 | Evaluar la estructura actual de sectores y puntos de entrega. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.03 | Determinar si Sector representa Territorio y si Punto de entrega representa una ubicación física independiente de la Junta de Vecinos. | Requiere decisión funcional | T | Sector funciona como territorio administrable. Confirmar equivalencia institucional y preservar Punto como ubicación física independiente. |
| 5.04 | No asumir que una Junta de Vecinos y un punto de entrega son necesariamente la misma entidad. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.05 | Administrar territorios. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.06 | Administrar Juntas de Vecinos. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.07 | Asociar JJVV a territorios. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.08 | Identificar jardines infantiles u otras organizaciones participantes cuando corresponda. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.09 | Asociar usuarios a organizaciones. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.10 | Asociar beneficiarios a organizaciones. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.11 | Asociar puntos de entrega a territorios. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.12 | Consultar los puntos disponibles por territorio. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.13 | Conservar el historial de asociaciones. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |
| 5.14 | Generar estadísticas por territorio y organización. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 5.15 | Corregir el problema actual donde los puntos de entrega no cargan al seleccionar un sector. | Cumple parcialmente | T | El filtro por campaña exige horarios y E2.1 dejó vacía su tabla. Reproducir antes de corregir y conservar la exigencia vigente de programación. |
| 5.16 | Verificar los selectores dependientes en todos los formularios. | Cumple parcialmente | T | El filtro por campaña exige horarios y E2.1 dejó vacía su tabla. Reproducir antes de corregir y conservar la exigencia vigente de programación. |
| 5.17 | No inventar asociaciones para registros históricos. Presentar una estrategia de transición si se necesitan nuevas relaciones o migraciones. | Cumple parcialmente | T | Reproducir con una campaña, un sector y puntos programados y sin programar. Verificar permisos y los estados del selector. |

### 6. Módulo 3 — Registro de beneficiarios

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 6.01 | Garantizar el registro digital mediante una interfaz web adaptable a computadores, teléfonos y tablets. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.02 | Nombre completo del niño o niña. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.03 | RUT del niño o niña. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.04 | Fecha de nacimiento. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.05 | Edad calculada. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.06 | Sexo del beneficiario. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.07 | Rango de edad. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 6.08 | Territorio. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.09 | Junta de Vecinos u organización de origen. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 6.10 | Campaña. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.11 | Nombre completo del adulto responsable. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.12 | RUT del adulto responsable. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.13 | Punto de entrega. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.14 | Estado de la inscripción. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.15 | 0 a 3 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 6.16 | 4 a 7 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 6.17 | 8 a 10 años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 6.18 | Revisar la regla actual de edad mínima de un año, ya que el documento contempla beneficiarios de cero años. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 6.19 | Calcular la edad mediante una fecha de referencia consistente por campaña. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.20 | Mantener obligatorio el RUT del adulto responsable. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.21 | No confundir el sexo del beneficiario con el sexo recomendado de un juguete. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |
| 6.22 | No inventar datos personales faltantes ni modificar registros históricos automáticamente. | Cumple parcialmente | R | Comprobar persistencia, presentación y reglas de alta con datos sintéticos y casos de frontera. |

### 7. Módulo 4 — Validación y duplicados

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 7.01 | Validación del formato del RUT. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.02 | Validación del dígito verificador. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.03 | Normalización de RUT. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.04 | Validación de fechas de nacimiento. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.05 | Validación de edades. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.06 | Validación de campos requeridos. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.07 | Búsqueda de beneficiarios existentes. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.08 | Detección de duplicados exactos. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.09 | Detección de posibles duplicados. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.10 | Gestión de registros observados. | Requiere decisión funcional | V | Existen revisión de duplicados y solicitudes de rechazo. Definir observación, validación, motivos, actores, transiciones e historial. |
| 7.11 | Revisión municipal de coincidencias. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.12 | Registro de decisiones y motivos. | Requiere decisión funcional | V | Existen revisión de duplicados y solicitudes de rechazo. Definir observación, validación, motivos, actores, transiciones e historial. |
| 7.13 | Historial de validaciones. | Requiere decisión funcional | V | Existen revisión de duplicados y solicitudes de rechazo. Definir observación, validación, motivos, actores, transiciones e historial. |
| 7.14 | Interfaz. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.15 | API. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.16 | Servicios de negocio. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.17 | Base de datos. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.18 | Transacciones. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.19 | Concurrencia. | Cumple parcialmente | V | Verificar detección, resolución trazable y confidencialidad con concurrencia y registros sintéticos. |
| 7.20 | No revelar datos personales de otras organizaciones a usuarios sin autorización. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 7.21 | Comprobar el funcionamiento de registros observados y su relación con las solicitudes existentes. | Requiere decisión funcional | V | Existen revisión de duplicados y solicitudes de rechazo. Definir observación, validación, motivos, actores, transiciones e historial. |

### 8. Módulo 5 — Base de datos y API REST

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 8.01 | Usuarios. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.02 | Roles. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.03 | Permisos. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.04 | Beneficiarios. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.05 | Adultos responsables. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.06 | Territorios. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.07 | Juntas de Vecinos. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 8.08 | Organizaciones participantes. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.09 | Campañas. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.10 | Inscripciones. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.11 | Juguetes. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.12 | Inventario. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.13 | Asignaciones. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.14 | Puntos de entrega. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.15 | Programaciones. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.16 | Entregas. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.17 | Comprobantes. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.18 | Evidencias. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.19 | Solicitudes. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.20 | Auditorías. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.21 | Claves primarias. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.22 | Claves foráneas. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.23 | Restricciones de unicidad. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.24 | Integridad referencial. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.25 | Índices. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.26 | Transacciones. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.27 | Concurrencia. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.28 | Validaciones. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.29 | Autorización. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.30 | Paginación. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.31 | Rendimiento. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.32 | Respuestas HTTP. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.33 | Protección de información personal. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.34 | Mantener la comunicación mediante API REST entre React y Laravel. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 8.35 | No conectar ni modificar Supabase durante esta etapa. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |

### 9. Módulo 6 — Gestión municipal

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 9.01 | Consultar beneficiarios. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.02 | Buscar por datos autorizados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.03 | Filtrar por campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.04 | Filtrar por territorio. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.05 | Filtrar por JJVV. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 9.06 | Filtrar por organización. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 9.07 | Filtrar por rango de edad. | No cumple | P | La pantalla municipal actual muestra búsqueda y campaña. Completar filtros o bandeja según el alcance y validar backend y frontend. |
| 9.08 | Filtrar por sexo. | No cumple | P | La pantalla municipal actual muestra búsqueda y campaña. Completar filtros o bandeja según el alcance y validar backend y frontend. |
| 9.09 | Filtrar por estado. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.10 | Revisar registros observados. | No cumple | V | La pantalla municipal actual muestra búsqueda y campaña. Completar filtros o bandeja según el alcance y validar backend y frontend. |
| 9.11 | Revisar duplicados. | No cumple | V | La pantalla municipal actual muestra búsqueda y campaña. Completar filtros o bandeja según el alcance y validar backend y frontend. |
| 9.12 | Consultar solicitudes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.13 | Gestionar campañas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.14 | Consultar estadísticas generales. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.15 | Consultar el avance de registros. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.16 | Consultar el avance de entregas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.17 | Mantener las funcionalidades de abastecimiento simplificadas aprobadas anteriormente. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 9.18 | No reincorporar automáticamente los módulos eliminados de proveedores, categorías, compras y costos por campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |

### 10. Planificación de regalos y licitación

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 10.01 | Total de beneficiarios registrados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.02 | Total de beneficiarios válidos. | No cumple | P | Agregar demanda preliminar y validada, observaciones y brecha según definiciones institucionales aprobadas. |
| 10.03 | Total de registros observados. | No cumple | P | Agregar demanda preliminar y validada, observaciones y brecha según definiciones institucionales aprobadas. |
| 10.04 | Total de posibles duplicados. | No cumple | P | Agregar demanda preliminar y validada, observaciones y brecha según definiciones institucionales aprobadas. |
| 10.05 | Cantidad de regalos requeridos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.06 | Cantidad de regalos disponibles. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.07 | Cantidad de regalos reservados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.08 | Cantidad de regalos entregados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.09 | Cantidad de regalos pendientes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.10 | Diferencias entre necesidades y existencias. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.11 | Campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.12 | Territorio. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.13 | Junta de Vecinos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.14 | Organización. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.15 | Sexo. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 10.16 | Rango de edad. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 10.17 | Generar una matriz de planificación con los rangos 0-3, 4-7 y 8-10 años diferenciados por sexo. | No cumple | R | El registro aplica 1–10 y los reportes agrupan por edad individual. Aprobar 0–10 y las bandas 0–3, 4–7 y 8–10 con edad de referencia coherente. |
| 10.18 | Permitir exportar esta información a Excel para apoyar el proceso de licitación en Mercado Público. | No cumple | P | Agregar demanda preliminar y validada, observaciones y brecha según definiciones institucionales aprobadas. |
| 10.19 | No integrar automáticamente Mercado Público ni crear procesos de compra que no fueron solicitados. | Cumple | G | La integración, las compras nuevas y el acceso a Mercado Público quedan fuera de E3.1. |
| 10.20 | Diferenciar claramente las cantidades preliminares de las cantidades correspondientes a beneficiarios validados. | No cumple | P | Agregar demanda preliminar y validada, observaciones y brecha según definiciones institucionales aprobadas. |

### 11. Abastecimiento y distribución

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 11.01 | Nombre del juguete. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.02 | Código SKU. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.03 | Cantidad. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.04 | Estado automático Disponible o Sin stock. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.05 | Reposición. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.06 | Bodega central. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.07 | Distribución a puntos de entrega. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.08 | Registro correcto de juguetes. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.09 | Confirmación de operaciones. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.10 | SKU único. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.11 | Control de stock. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.12 | Stock físico. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.13 | Stock reservado. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.14 | Stock disponible. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.15 | Movimientos de inventario. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.16 | Distribución por punto. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.17 | Prevención de existencias negativas. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.18 | Prevención de operaciones duplicadas. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.19 | Auditoría. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |
| 11.20 | Reversión autorizada de operaciones. | Requiere decisión funcional | I | Definir relación juguete–grupo y operaciones de reversión. Las anulaciones de entrega existentes tienen su propio flujo. |
| 11.21 | Evaluar si se necesita relacionar los juguetes con los grupos de planificación por edad y sexo para asegurar una distribución correcta. | Requiere decisión funcional | I | Definir relación juguete–grupo y operaciones de reversión. Las anulaciones de entrega existentes tienen su propio flujo. |
| 11.22 | No reincorporar campos eliminados del formulario de juguetes sin presentar primero una propuesta y obtener autorización cuando corresponda. | Cumple parcialmente | I | Revalidar saldos, auditoría, idempotencia y permisos con la suite de inventario y concurrencia. |

### 12. Campañas y programación

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 12.01 | Mantener la gestión de campañas. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.02 | Registro desde fines de septiembre hasta fines de octubre. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.03 | Entrega durante la última semana de noviembre. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.04 | Cierre posterior con reportes y rendición. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.05 | Nombre de campaña. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.06 | Año. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.07 | Periodo de inscripción. | Cumple parcialmente | C | El modelo usa un intervalo de campaña y programación por punto; definir ventanas independientes si son necesarias. |
| 12.08 | Periodo de entrega. | Cumple parcialmente | C | El modelo usa un intervalo de campaña y programación por punto; definir ventanas independientes si son necesarias. |
| 12.09 | Estado. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.10 | Territorios participantes. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.11 | Organizaciones participantes. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.12 | Puntos de entrega. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.13 | Fecha y horario de cada punto. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.14 | Mantener las constancias de retiro. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.15 | Lugar de entrega. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.16 | Dirección. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.17 | Territorio. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.18 | Fecha. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.19 | Hora de inicio. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.20 | Hora de término. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.21 | Utilizar la zona horaria America/Santiago. | Cumple parcialmente | C | La programación y la entrega utilizan America/Santiago; el reporte agrupa eventos en UTC. Probar la frontera de día local. |
| 12.22 | No inventar horarios para puntos históricos. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |
| 12.23 | No incorporar bloqueos automáticos por fecha que cambien las reglas de negocio sin autorización. | Cumple parcialmente | C | Verificar fechas, constancia y programación de extremo a extremo con datos sintéticos. |

### 13. Módulo 7 — Entrega de regalos

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 13.01 | Búsqueda del beneficiario. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.02 | Consulta por RUT o código autorizado. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.03 | Identificación del adulto responsable. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.04 | Verificación del punto asignado. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.05 | Verificación de inscripción. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.06 | Verificación de asignación. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.07 | Verificación de stock reservado. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.08 | Confirmación de entrega. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.09 | Firma electrónica simple. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.10 | Fotografía opcional. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.11 | Fecha y hora efectiva. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.12 | Identificación del funcionario. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.13 | Comprobante de entrega. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.14 | Historial. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.15 | Auditoría. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.16 | Bloqueo de entregas duplicadas. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.17 | Consultar inscripción. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.18 | Entregas pendientes. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.19 | Entregas completadas. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.20 | Registrar la recepción conforme. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.21 | Guardar la firma. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.22 | Registrar la fotografía cuando corresponda. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.23 | Descontar el stock físico y reservado de manera atómica. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.24 | Actualizar el estado. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.25 | Generar el comprobante. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.26 | Registrar la auditoría. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.27 | Actualizar la interfaz. | Cumple parcialmente | D | El formulario incrementa la revisión tras confirmar y la lista depende de esa revisión. Repetir en Chrome con un Entregador sintético. |
| 13.28 | Verificar que la información se actualice automáticamente sin recargar manualmente la página. | Cumple parcialmente | D | El formulario incrementa la revisión tras confirmar y la lista depende de esa revisión. Repetir en Chrome con un Entregador sintético. |
| 13.29 | Conservar la restricción de acceso por punto de entrega. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |
| 13.30 | Mantener deshabilitado el antiguo módulo de autorizaciones de terceros. | Cumple parcialmente | D | Las rutas publicadas omiten la autorización de terceros. Repetir la regresión de DeliveryWorkflowIntegrationTest:464–520. |
| 13.31 | No permitir que un QR sustituya la identificación del adulto responsable ni la confirmación de recepción. | Cumple parcialmente | D | Revalidar el recorrido completo por punto, la evidencia privada, la actualización de pantalla y las carreras. |

### 14. Código QR

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 14.01 | Evaluar e implementar esta funcionalidad si no existe, utilizando herramientas gratuitas y compatibles con la arquitectura actual. | No cumple | Q | Incorporar QR opaco y lectura local con búsqueda manual, respetando autorización y confirmación actuales. |
| 14.02 | Identificar una inscripción mediante un identificador opaco. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.03 | Poder incluirse en la constancia de retiro. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.04 | Permitir búsqueda rápida desde la aplicación. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.05 | No contener RUT, nombres ni información personal. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.06 | No funcionar como autorización automática de entrega. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.07 | Respetar los permisos del usuario. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.08 | Respetar la campaña y el punto asignado. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.09 | Mantener el bloqueo de entregas duplicadas. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |
| 14.10 | Permitir lectura mediante cámara y búsqueda manual alternativa. | No cumple | Q | No se localizó lector en el flujo de entrega. Probar generación y lectura en local y validar cámara física sobre HTTPS. |
| 14.11 | No depender de servicios externos de pago. | No cumple | Q | Incorporar QR opaco y lectura local con búsqueda manual, respetando autorización y confirmación actuales. |
| 14.12 | Considerar que el acceso a la cámara desde dispositivos remotos requerirá HTTPS. | No verificado | Q | No se localizó lector en el flujo de entrega. Probar generación y lectura en local y validar cámara física sobre HTTPS. |
| 14.13 | Dejar identificada cualquier validación física pendiente. | Cumple parcialmente | Q | La búsqueda por código existente cubre parte del requisito. Cualquier QR deberá usar un identificador opaco y heredar los controles del endpoint. |

### 15. Módulo 8 — Reportes y rendición

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 15.01 | Beneficiarios por territorio. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.02 | Beneficiarios por Junta de Vecinos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.03 | Beneficiarios por organización. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 15.04 | Beneficiarios por rango de edad. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.05 | Beneficiarios por sexo. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.06 | Beneficiarios por campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.07 | Beneficiarios registrados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.08 | Beneficiarios validados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.09 | Registros observados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.10 | Duplicados detectados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.11 | Regalos requeridos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.12 | Regalos disponibles. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.13 | Regalos distribuidos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.14 | Regalos entregados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.15 | Regalos pendientes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.16 | Entregas anuladas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.17 | Inventario por punto. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.18 | Estadísticas temporales. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.19 | Avance de la campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.20 | Rendición final. | No cumple | P | Construir y verificar conciliación con saldos iniciales y finales, entradas, distribución interna, salidas y reversiones. |
| 15.21 | Permitir exportar a Excel real en formato XLSX. | Cumple parcialmente | P | Reusar ReportExport y ReportingTest. Validar XLSX, fórmulas, filtros y extracción de una campaña completa por encima de 10.000 filas. |
| 15.22 | Revisar los mecanismos de exportación desarrollados anteriormente antes de crear otros nuevos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.23 | Respetar los filtros seleccionados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.24 | Respetar los permisos. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.25 | Identificar la campaña. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.26 | Identificar el periodo consultado. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.27 | Mostrar totales consistentes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.28 | Diferenciar entregas efectivas de anuladas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.29 | Evitar contabilizar duplicados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.30 | Evitar fórmulas maliciosas en Excel. | Cumple parcialmente | P | Reusar ReportExport y ReportingTest. Validar XLSX, fórmulas, filtros y extracción de una campaña completa por encima de 10.000 filas. |
| 15.31 | Minimizar los datos personales exportados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.32 | Registrar la exportación cuando corresponda. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.33 | Cantidad de regalos disponibles inicialmente. | No cumple | P | Construir y verificar conciliación con saldos iniciales y finales, entradas, distribución interna, salidas y reversiones. |
| 15.34 | Entradas de inventario. | No cumple | P | Construir y verificar conciliación con saldos iniciales y finales, entradas, distribución interna, salidas y reversiones. |
| 15.35 | Distribuciones. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.36 | Entregas efectivas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.37 | Reversiones. | No cumple | P | Construir y verificar conciliación con saldos iniciales y finales, entradas, distribución interna, salidas y reversiones. |
| 15.38 | Existencias finales. | No cumple | P | Construir y verificar conciliación con saldos iniciales y finales, entradas, distribución interna, salidas y reversiones. |
| 15.39 | Entregas pendientes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 15.40 | No afirmar que un formato está oficialmente aprobado por Contraloría sin contar con el formato institucional correspondiente. | Requiere decisión funcional | P | Obtener formato y criterios institucionales antes de afirmar aprobación. |

### 16. Dashboard municipal

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 16.01 | Revisar y completar el dashboard del Administrador. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.02 | Beneficiarios registrados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.03 | Beneficiarios validados. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.04 | Registros observados. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.05 | Posibles duplicados. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.06 | Regalos requeridos. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.07 | Stock disponible. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.08 | Regalos entregados. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.09 | Regalos pendientes. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.10 | Porcentaje de avance de entrega. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.11 | Avance por territorio. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.12 | Avance por JJVV. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 16.13 | Distribución por rango de edad. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |
| 16.14 | Distribución por sexo. | No cumple | P | El panel agrega datos de PostgreSQL. Completar el indicador solicitado, su denominador y el alcance de campaña. |
| 16.15 | Evolución temporal. | Cumple parcialmente | P | El panel agrupa entregas efectivas por día UTC. Verificar alcance y frontera del día local. |
| 16.16 | No utilizar valores estáticos o simulados en las pantallas operativas. | Cumple parcialmente | P | Conciliar resultados con una fixture conocida y verificar cada filtro y exportación autorizada. |

### 17. Diseño y experiencia de usuario

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 17.01 | Conservar el diseño visual actual de Navidad Solidaria Municipal. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.02 | Interfaz en español de Chile. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.03 | Navegación intuitiva. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.04 | Botones grandes. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.05 | Formularios sencillos. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.06 | Mensajes de éxito. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.07 | Mensajes de error comprensibles. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.08 | Confirmaciones de acciones importantes. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.09 | Indicadores de carga. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.10 | Diseño responsive. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.11 | Accesibilidad. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.12 | Compatibilidad con computadores, tablets y teléfonos. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |
| 17.13 | No mostrar módulos ni acciones que el usuario no tenga permiso para utilizar. | No verificado | B | Hay componentes responsive y capturas históricas. Repetir en Chrome con tres roles, tres tamaños y recorrido de teclado. |

### 18. Seguridad y protección de datos

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 18.01 | Hash seguro de contraseñas. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 18.02 | Cifrado de datos sensibles existentes. | Cumple parcialmente | R | RutProtectionServiceTest pasó en E3.1. Falta repetir los recorridos API, acceso, registros y exportación. |
| 18.03 | Protección de RUT. | Cumple parcialmente | R | RutProtectionServiceTest pasó en E3.1. Falta repetir los recorridos API, acceso, registros y exportación. |
| 18.04 | Validaciones de entrada. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.05 | Protección CSRF. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.06 | Prevención de XSS. | No verificado | B | Revisar parámetros SQL, salidas HTML, políticas del navegador y exportación. Ejecutar pruebas defensivas locales. |
| 18.07 | Prevención de inyección SQL. | No verificado | B | Revisar parámetros SQL, salidas HTML, políticas del navegador y exportación. Ejecutar pruebas defensivas locales. |
| 18.08 | Control de sesiones. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 18.09 | Limitación de intentos de acceso. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 18.10 | Autorización por recurso. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.11 | Separación por organización. | No cumple | O | Diseñar organizaciones y membresías históricas separadas de los puntos físicos. Validar ámbitos en API y navegador. |
| 18.12 | Separación por punto de entrega. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.13 | Almacenamiento privado de firmas. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.14 | Almacenamiento privado de fotografías. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.15 | Protección de comprobantes. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.16 | Auditoría. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.17 | Protección de credenciales. | Cumple parcialmente | A | La demo protege cuentas sintéticas con DPAPI. Verificar exclusiones del paquete y custodia institucional. |
| 18.18 | Respaldos. | Requiere infraestructura externa | B | Validar restauración de PostgreSQL y evidencia privada, con claves custodiadas y objetivos institucionales de recuperación. |
| 18.19 | Recuperación. | Requiere infraestructura externa | B | Validar restauración de PostgreSQL y evidencia privada, con claves custodiadas y objetivos institucionales de recuperación. |
| 18.20 | Controles de continuidad administrativa. | Cumple parcialmente | A | Validar el flujo completo con los tres roles y cuentas sintéticas en PostgreSQL desechable. |
| 18.21 | Prevención de reutilización de autorizaciones de recuperación. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.22 | No exponer información sensible mediante respuestas API, archivos públicos, registros de depuración o exportaciones no autorizadas. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.23 | Mantener los mecanismos de seguridad desarrollados anteriormente. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |
| 18.24 | No debilitar la seguridad para facilitar pruebas o despliegues gratuitos. | Cumple parcialmente | B | Verificar restricciones, respuestas y permisos por recurso en la suite aislada. |

### 19. Rendimiento y escalabilidad

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 19.01 | Realizar pruebas locales con datos completamente sintéticos que representen una campaña de esa magnitud. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.02 | Registro de beneficiarios. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.03 | Búsquedas. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.04 | Detección de duplicados. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.05 | Filtros. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.06 | Paginación. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.07 | Estadísticas. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.08 | Reportes. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.09 | Exportación a Excel. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.10 | Entregas concurrentes. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.11 | Consumo de memoria. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.12 | Tiempos de respuesta. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.13 | Consultas innecesarias. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.14 | Índices. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.15 | Integridad del inventario. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.16 | Medir los resultados reales y documentarlos. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.17 | No inventar métricas ni afirmar capacidad de producción basándose únicamente en pruebas locales. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |
| 19.18 | No ejecutar pruebas de carga contra Supabase ni servicios externos. | No verificado | X | Pendiente medir con 13.500 registros sintéticos en PostgreSQL desechable, registrar resultados y reconciliar saldos. El caso de exportación debe cubrir más de 10.000 filas. |

### 20. Persistencia y arranque

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 20.01 | Start.ps1. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |
| 20.02 | Stop.ps1. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |
| 20.03 | Account.ps1. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |
| 20.04 | Garantizar que el sistema pueda reiniciarse sin perder información. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |
| 20.05 | Corregir de forma segura los problemas relacionados con archivos de estado obsoletos, procesos anteriores y puertos ocupados. | Cumple parcialmente | S | Start se detiene ante cualquier archivo de estado. Implementar validación completa anterior a la limpieza, arranque idempotente y tratamiento de puertos ocupados. |
| 20.06 | No finalizar procesos ajenos al proyecto. | Cumple parcialmente | S | Stop valida ejecutable y hora de inicio por PID. Probar estado obsoleto, PID reutilizado y fallo parcial en un clon. |
| 20.07 | Mantener la demostración persistente en el puerto 5175. | Cumple | S | GET /login devolvió HTTP 200 en 5175. Queda pendiente la validación autenticada. |
| 20.08 | Separar las bases de datos de pruebas automatizadas de la demostración persistente. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |
| 20.09 | No ejecutar migrate:fresh ni seeders destructivos sobre datos existentes. | Cumple parcialmente | S | Reproducir el arranque y reinicio en un clon desechable, incluidos estado obsoleto, PID reutilizado y puertos ocupados. |

### 21. Pruebas obligatorias

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 21.01 | Ejecutar pruebas unitarias, funcionales, de integración, seguridad, concurrencia y navegador. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.02 | Beneficiarios de cero años. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.03 | Límites de los rangos de edad. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.04 | RUT válido e inválido. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.05 | Beneficiarios sin RUT según las reglas aprobadas. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.06 | Duplicados entre JJVV. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.07 | Duplicados entre jardines infantiles y JJVV. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.08 | Registros observados. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.09 | Restricciones por territorio. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.10 | Restricciones por organización. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.11 | Restricciones por punto. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.12 | Carga de puntos al seleccionar un sector. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.13 | Creación de usuarios. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.14 | Registro de beneficiarios. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.15 | Asignación de juguetes. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.16 | Distribución de stock. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.17 | Lectura QR. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.18 | Firma electrónica. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.19 | Fotografía opcional. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.20 | Entregas concurrentes. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.21 | Prevención de entregas duplicadas. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.22 | Reportes. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.23 | Exportaciones Excel. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.24 | Rendición. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.25 | Persistencia después de reiniciar servicios. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.26 | Acceso no autorizado. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.27 | PHPUnit. | Cumple parcialmente | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.28 | Laravel Pint. | Cumple | X | La comprobación indicada pasó en E3.1. Véase el informe para el comando y el alcance. |
| 21.29 | Oxlint. | Cumple | X | La comprobación indicada pasó en E3.1. Véase el informe para el comando y el alcance. |
| 21.30 | TypeScript. | Cumple | X | La comprobación indicada pasó en E3.1. Véase el informe para el comando y el alcance. |
| 21.31 | Build de React. | Cumple | X | La comprobación indicada pasó en E3.1. Véase el informe para el comando y el alcance. |
| 21.32 | Chrome mediante DevTools. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.33 | No eliminar pruebas válidas ni reducir sus exigencias para obtener resultados satisfactorios. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |
| 21.34 | Documentar las pruebas físicas pendientes. | No verificado | X | Pendiente ejecutar y documentar el caso obligatorio en el entorno aislado. En E3.1 se ejecutó la suite unitaria de PHPUnit. |

### 22. Preparación futura para Render

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 22.01 | Docker. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.02 | Render. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.03 | GitHub privado. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.04 | Supabase PostgreSQL. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.05 | Supabase Storage privado. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.06 | HTTPS. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.07 | Variables de entorno. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.08 | Sesiones de Laravel. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.09 | Persistencia de archivos. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.10 | Respaldos. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.11 | Mecanismos independientes de seguridad. | Requiere infraestructura externa | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.12 | Identificar cambios necesarios para el futuro despliegue. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |
| 22.13 | No publicar todavía la aplicación. | Cumple | G | Restricción respetada en E3.1. |
| 22.14 | No crear servicios remotos, repositorios, recursos facturables ni modificar Supabase durante E3. | Cumple | G | Restricción respetada en E3.1. |
| 22.15 | No considerar los planes gratuitos adecuados automáticamente para producción municipal. | No verificado | X | Preparación futura. Validar el requisito en infraestructura institucional aprobada y ensayar recuperación según el informe. |

### 23. Restricciones obligatorias

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 23.01 | Presupuesto adicional de $0 CLP. | Cumple | G | Restricción respetada en E3.1. |
| 23.02 | Trabajar directamente en el proyecto principal. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.03 | No utilizar worktrees. | Cumple | G | Restricción respetada en E3.1. |
| 23.04 | No modificar backend/.env. | Cumple | G | Restricción respetada en E3.1. |
| 23.05 | No conectarse a Supabase. | Cumple | G | Restricción respetada en E3.1. |
| 23.06 | No realizar despliegues. | Cumple | G | Restricción respetada en E3.1. |
| 23.07 | No activar facturación. | Cumple | G | Restricción respetada en E3.1. |
| 23.08 | No contratar servicios. | Cumple | G | Restricción respetada en E3.1. |
| 23.09 | No realizar commits sin autorización. | Cumple | G | Restricción respetada en E3.1. |
| 23.10 | No eliminar datos históricos. | Cumple | G | Restricción respetada en E3.1. |
| 23.11 | No modificar contraseñas existentes. | Cumple | G | Restricción respetada en E3.1. |
| 23.12 | No alterar automáticamente cuentas, permisos o asociaciones históricas. | Cumple | G | Restricción respetada en E3.1. |
| 23.13 | No introducir comentarios dentro del código. | Cumple | G | Restricción respetada en E3.1. |
| 23.14 | Conservar los paquetes anteriores. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.15 | Conservar todos los archivos privados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.16 | Mantener la demostración persistente protegida. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.17 | Antes de modificar el esquema, incorporar nuevas migraciones o cambiar reglas de negocio previamente aprobadas, presentar una propuesta consolidada y solicitar autorización. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.18 | Agrupar las decisiones pendientes para evitar solicitudes de aprobación innecesarias. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 23.19 | Realizar las pruebas que modifican datos exclusivamente en entornos desechables verificados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 24. Forma de trabajo

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 24.01 | E3.1 — Auditoría completa y matriz de cumplimiento. | Cumple | G | El informe y la matriz corresponden a E3.1. |
| 24.02 | E3.2 — Territorios, JJVV, organizaciones y usuarios. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.03 | E3.3 — Registro, rangos de edad, validación y duplicados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.04 | E3.4 — Gestión municipal y planificación. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.05 | E3.5 — Entregas y QR. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.06 | E3.6 — Reportes, Excel y rendición. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.07 | E3.7 — Seguridad, rendimiento y pruebas integrales. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.08 | E3.8 — Documentación y consolidación. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.09 | Durante la auditoría, identificar todas las funcionalidades existentes que ya cumplen correctamente los requisitos. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.10 | Después de la auditoría, corregir de forma autónoma los defectos que no impliquen nuevas migraciones, cambios de reglas de negocio, modificaciones de datos persistentes, costos ni riesgos adicionales. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.11 | Solicitar una única autorización consolidada para los cambios estructurales y funcionales que la requieran. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 24.12 | No avanzar a modificaciones de alto riesgo sin autorización. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 25. Documentación y entrega

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 25.01 | docs/matriz-cumplimiento-municipal-e3.md | Cumple | G | Documento entregado en E3.1. |
| 25.02 | docs/auditoria-integral-e3.md | Cumple | G | Documento entregado en E3.1. |
| 25.03 | docs/requerimientos-funcionales.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.04 | docs/arquitectura.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.05 | docs/modelo-datos.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.06 | docs/manual-usuario.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.07 | docs/manual-tecnico.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.08 | docs/instalacion.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.09 | docs/pruebas.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.10 | docs/seguridad.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.11 | docs/preparacion-render.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.12 | README.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.13 | AGENTS.md | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.14 | Actualizar los diagramas de arquitectura y entidad-relación. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.15 | Documentar los flujos de Administrador, Encargado y Entregador. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.16 | Generar su verificación SHA-256. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 25.17 | No incluir contraseñas, claves privadas, archivos .env ni respaldos con datos personales. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 26. Criterios de aceptación final

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 26.01 | Todos los requisitos municipales estén identificados individualmente. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.02 | Cada requisito obligatorio tenga evidencia de funcionamiento. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.03 | Los requisitos parciales hayan sido corregidos. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.04 | Las decisiones funcionales pendientes hayan sido resueltas. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.05 | Los siete módulos municipales estén cubiertos. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.06 | Los reportes y exportaciones funcionen. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.07 | Las pruebas de duplicidad y concurrencia sean satisfactorias. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.08 | Los permisos funcionen en backend y frontend. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.09 | Los datos históricos se conserven. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.10 | Los resultados de pruebas sean reproducibles. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.11 | Las limitaciones físicas y de infraestructura estén documentadas. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 26.12 | No declarar un cumplimiento del 100 % si existen requisitos sin implementar, sin verificar o pendientes de autorización. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

### 27. Informe de resultados

| ID | Requisito del encargo | Estado | Evidencia | Brecha y acción |
| --- | --- | --- | --- | --- |
| 27.01 | Estado real del proyecto. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.02 | Matriz completa de cumplimiento. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.03 | Cantidad de requisitos evaluados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.04 | Cantidad de requisitos cumplidos. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.05 | Cantidad de requisitos parciales. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.06 | Cantidad de requisitos pendientes. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.07 | Porcentaje de cumplimiento verificable. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.08 | Errores encontrados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.09 | Riesgos encontrados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.10 | Funcionalidades faltantes. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.11 | Archivos involucrados. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.12 | Migraciones necesarias. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.13 | Propuesta de implementación. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.14 | Decisiones que requieren mi autorización. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.15 | Orden recomendado de ejecución. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.16 | Al finalizar cada subetapa, indicar brevemente qué se realizó, qué tecnologías se utilizaron, qué pruebas se ejecutaron y qué limitaciones permanecen. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |
| 27.17 | El objetivo final es cumplir íntegramente los requerimientos de la Municipalidad de San Joaquín, sin perder los avances existentes ni comprometer la seguridad del sistema. | No verificado | G | Criterio de gestión, documentación o aceptación. Verificar contra el informe de la fase correspondiente. |

## Cotejo E3.2 con el documento original

Se cotejó el documento «Requerimientos ENTREGA REGALOS - Municipalidad San Joaquín.docx», localizado en Descargas. SHA-256 `732D6CA9C9C8DA8AD0652F2BB3464F0FA12A561A806BA2782A2B4EE3EFF08056`. El acta presenta el problema, siete módulos y un cronograma propuesto. 13.500 regalos y siete territorios son referencias operativas. Las fechas son estimadas. El texto pide ingresar RUT infantil y deja sin especificar los casos sin RUT. E3.2 mantiene disponible el campo con validación al informarlo. La lectura QR se plantea como eventual en el módulo y figura además en la fase de noviembre, por lo que sigue en el alcance de entrega.

El indicador funcional de referencia cubre **53 requisitos** extraídos de los módulos, objetivos y proceso descrito. Se conservan las clasificaciones iniciales hasta reproducir los recorridos. **0/53 verificados integralmente** con evidencia de esta etapa. **40 con evidencia parcial** y **13 con brecha funcional**. El 6,2 % de E3.1 corresponde al registro de 532 criterios de alcance mixto.

| ID municipal | Bloque | Requisito | ID en E3.1 | Estado inicial |
| --- | --- | --- | --- | --- |
| M01 | Acceso | Inicio de sesión | 4.01 | Cumple parcialmente |
| M02 | Acceso | Perfiles Municipalidad y JJVV | 4.02 | Cumple parcialmente |
| M03 | Acceso | Roles y permisos | 4.03 | Cumple parcialmente |
| M04 | Acceso | Usuario asociado a territorio | 4.04 | Cumple parcialmente |
| M05 | Acceso | Usuario asociado a JJVV | 4.04 | Cumple parcialmente |
| M06 | Registro | Ingreso digital web o móvil por las JJVV | 6.01 | Cumple parcialmente |
| M07 | Registro | Ingreso de RUT infantil | 6.03 | Cumple parcialmente |
| M08 | Registro | Ingreso de sexo | 6.06 | Cumple parcialmente |
| M09 | Registro | Edad del beneficiario | 6.05 | Cumple parcialmente |
| M10 | Registro | Rango 0–3 años | 6.15 | No cumple |
| M11 | Registro | Rango 4–7 años | 6.16 | No cumple |
| M12 | Registro | Rango 8–10 años | 6.17 | No cumple |
| M13 | Registro | Territorio de origen | 6.08 | Cumple parcialmente |
| M14 | Registro | Junta de Vecinos de origen | 6.09 | No cumple |
| M15 | Registro | Nombre del adulto responsable | 6.11 | Cumple parcialmente |
| M16 | Registro | RUT del adulto responsable | 6.12, 6.20 | Cumple parcialmente |
| M17 | Validación | Validación de RUT | 7.01, 7.02 | Cumple parcialmente |
| M18 | Validación | Búsqueda de beneficiarios existentes | 7.07 | Cumple parcialmente |
| M19 | Validación | Detección de duplicados | 7.08, 7.09 | Cumple parcialmente |
| M20 | Validación | Cruce de Jardín Infantil y JJVV | Documentado directamente en el DOCX | Cumple parcialmente |
| M21 | Validación | Registros observados | 7.10 | No cumple |
| M22 | Datos y API | Base de datos municipal central | Documentado directamente en el DOCX | Cumple parcialmente |
| M23 | Datos y API | Almacenar beneficiarios | 8.04 | Cumple parcialmente |
| M24 | Datos y API | Almacenar usuarios | 8.01 | Cumple parcialmente |
| M25 | Datos y API | Almacenar JJVV | 8.07 | No cumple |
| M26 | Datos y API | Almacenar territorios | 8.06 | Cumple parcialmente |
| M27 | Datos y API | Almacenar campañas | 8.09 | Cumple parcialmente |
| M28 | Datos y API | Almacenar entregas | 8.16 | Cumple parcialmente |
| M29 | Datos y API | Comunicación API REST | 8.34 | Cumple parcialmente |
| M30 | Gestión | Consultar beneficiarios | 9.01 | Cumple parcialmente |
| M31 | Gestión | Buscar beneficiarios | 9.02 | Cumple parcialmente |
| M32 | Gestión | Validar registros | 7.13 | No cumple |
| M33 | Gestión | Revisar duplicados | 9.11 | Cumple parcialmente |
| M34 | Gestión | Consultar estados | 9.09 | Cumple parcialmente |
| M35 | Gestión | Estadísticas generales | 9.14 | Cumple parcialmente |
| M36 | Planificación | Estimar cantidades requeridas | 10.05 | Cumple parcialmente |
| M37 | Planificación | Agrupar demanda por sexo y banda para licitación | 10.17 | No cumple |
| M38 | Entrega | Buscar beneficiario | 13.01 | Cumple parcialmente |
| M39 | Entrega | Identificar adulto responsable | 13.03 | Cumple parcialmente |
| M40 | Entrega | Lectura QR prevista en fase de noviembre | 14.01 | No cumple |
| M41 | Entrega | Confirmar y registrar recepción conforme | 13.08, 13.20 | Cumple parcialmente |
| M42 | Entrega | Firma y RUT del adulto | 13.03, 13.09 | Cumple parcialmente |
| M43 | Entrega | Fecha y hora efectiva | 13.11 | Cumple parcialmente |
| M44 | Entrega | Un regalo efectivo por beneficiario y campaña | Documentado directamente en el DOCX | Cumple parcialmente |
| M45 | Reportes | Cantidades por territorio | 15.01 | Cumple parcialmente |
| M46 | Reportes | Cantidades por JJVV | 15.02 | No cumple |
| M47 | Reportes | Cantidades por edad | 15.04 | No cumple |
| M48 | Reportes | Cantidades por sexo | 15.05 | No cumple |
| M49 | Reportes | Cantidades entregadas | 15.14 | Cumple parcialmente |
| M50 | Reportes | Cantidades pendientes | 15.15 | Cumple parcialmente |
| M51 | Reportes | Estadísticas temporales | 15.18 | Cumple parcialmente |
| M52 | Reportes | Exportar a Excel | 15.21 | Cumple parcialmente |
| M53 | Reportes | Rendición final | 15.20 | No cumple |

Cada criterio original conserva su ID y clasificación E3.1. La siguiente referencia lo vincula a un requisito municipal o indica la naturaleza del criterio que amplía el acta.

| ID E3.1 | Naturaleza | Referencia municipal |
| --- | --- | --- |
| 1.01 | Control de proceso | — |
| 1.02 | Control de proceso | — |
| 2.01 | Control de proceso | — |
| 2.02 | Control de proceso | — |
| 2.03 | Control de proceso | — |
| 2.04 | Control de proceso | — |
| 2.05 | Control de proceso | — |
| 2.06 | Control de proceso | — |
| 2.07 | Control de proceso | — |
| 2.08 | Control de proceso | — |
| 2.09 | Control de proceso | — |
| 2.10 | Control de proceso | — |
| 3.01 | Control de proceso | — |
| 3.02 | Control de proceso | — |
| 3.03 | Control de proceso | — |
| 3.04 | Control de proceso | — |
| 3.05 | Control de proceso | — |
| 3.06 | Control de proceso | — |
| 3.07 | Control de proceso | — |
| 3.08 | Control de proceso | — |
| 3.09 | Control de proceso | — |
| 3.10 | Control de proceso | — |
| 3.11 | Control de proceso | — |
| 3.12 | Control de proceso | — |
| 4.01 | Requerimiento municipal | M01 |
| 4.02 | Requerimiento municipal | M02 |
| 4.03 | Requerimiento municipal | M03 |
| 4.04 | Requerimiento municipal | M04, M05 |
| 4.05 | Funcionalidad adicional del encargo | — |
| 4.06 | Funcionalidad adicional del encargo | — |
| 4.07 | Funcionalidad adicional del encargo | — |
| 4.08 | Requisito técnico complementario | — |
| 4.09 | Funcionalidad adicional del encargo | — |
| 4.10 | Requisito técnico complementario | — |
| 4.11 | Requisito técnico complementario | — |
| 4.12 | Funcionalidad adicional del encargo | — |
| 4.13 | Funcionalidad adicional del encargo | — |
| 4.14 | Funcionalidad adicional del encargo | — |
| 4.15 | Funcionalidad adicional del encargo | — |
| 4.16 | Funcionalidad adicional del encargo | — |
| 4.17 | Funcionalidad adicional del encargo | — |
| 4.18 | Funcionalidad adicional del encargo | — |
| 4.19 | Funcionalidad adicional del encargo | — |
| 4.20 | Requisito técnico complementario | — |
| 4.21 | Funcionalidad adicional del encargo | — |
| 4.22 | Funcionalidad adicional del encargo | — |
| 4.23 | Funcionalidad adicional del encargo | — |
| 4.24 | Funcionalidad adicional del encargo | — |
| 4.25 | Funcionalidad adicional del encargo | — |
| 4.26 | Funcionalidad adicional del encargo | — |
| 4.27 | Funcionalidad adicional del encargo | — |
| 4.28 | Funcionalidad adicional del encargo | — |
| 4.29 | Funcionalidad adicional del encargo | — |
| 4.30 | Funcionalidad adicional del encargo | — |
| 4.31 | Funcionalidad adicional del encargo | — |
| 4.32 | Funcionalidad adicional del encargo | — |
| 4.33 | Funcionalidad adicional del encargo | — |
| 4.34 | Funcionalidad adicional del encargo | — |
| 4.35 | Funcionalidad adicional del encargo | — |
| 4.36 | Funcionalidad adicional del encargo | — |
| 4.37 | Funcionalidad adicional del encargo | — |
| 4.38 | Funcionalidad adicional del encargo | — |
| 4.39 | Funcionalidad adicional del encargo | — |
| 4.40 | Requisito técnico complementario | — |
| 5.01 | Funcionalidad adicional del encargo | — |
| 5.02 | Funcionalidad adicional del encargo | — |
| 5.03 | Funcionalidad adicional del encargo | — |
| 5.04 | Funcionalidad adicional del encargo | — |
| 5.05 | Funcionalidad adicional del encargo | — |
| 5.06 | Funcionalidad adicional del encargo | — |
| 5.07 | Funcionalidad adicional del encargo | — |
| 5.08 | Funcionalidad adicional del encargo | — |
| 5.09 | Funcionalidad adicional del encargo | — |
| 5.10 | Funcionalidad adicional del encargo | — |
| 5.11 | Funcionalidad adicional del encargo | — |
| 5.12 | Funcionalidad adicional del encargo | — |
| 5.13 | Funcionalidad adicional del encargo | — |
| 5.14 | Funcionalidad adicional del encargo | — |
| 5.15 | Funcionalidad adicional del encargo | — |
| 5.16 | Funcionalidad adicional del encargo | — |
| 5.17 | Funcionalidad adicional del encargo | — |
| 6.01 | Requerimiento municipal | M06 |
| 6.02 | Funcionalidad adicional del encargo | — |
| 6.03 | Requerimiento municipal | M07 |
| 6.04 | Funcionalidad adicional del encargo | — |
| 6.05 | Requerimiento municipal | M09 |
| 6.06 | Requerimiento municipal | M08 |
| 6.07 | Funcionalidad adicional del encargo | — |
| 6.08 | Requerimiento municipal | M13 |
| 6.09 | Requerimiento municipal | M14 |
| 6.10 | Funcionalidad adicional del encargo | — |
| 6.11 | Requerimiento municipal | M15 |
| 6.12 | Requerimiento municipal | M16 |
| 6.13 | Funcionalidad adicional del encargo | — |
| 6.14 | Funcionalidad adicional del encargo | — |
| 6.15 | Requerimiento municipal | M10 |
| 6.16 | Requerimiento municipal | M11 |
| 6.17 | Requerimiento municipal | M12 |
| 6.18 | Funcionalidad adicional del encargo | — |
| 6.19 | Funcionalidad adicional del encargo | — |
| 6.20 | Requerimiento municipal | M16 |
| 6.21 | Funcionalidad adicional del encargo | — |
| 6.22 | Funcionalidad adicional del encargo | — |
| 7.01 | Requerimiento municipal | M17 |
| 7.02 | Requerimiento municipal | M17 |
| 7.03 | Funcionalidad adicional del encargo | — |
| 7.04 | Requisito técnico complementario | — |
| 7.05 | Requisito técnico complementario | — |
| 7.06 | Requisito técnico complementario | — |
| 7.07 | Requerimiento municipal | M18 |
| 7.08 | Requerimiento municipal | M19 |
| 7.09 | Requerimiento municipal | M19 |
| 7.10 | Requerimiento municipal | M21 |
| 7.11 | Funcionalidad adicional del encargo | — |
| 7.12 | Funcionalidad adicional del encargo | — |
| 7.13 | Requerimiento municipal | M32 |
| 7.14 | Funcionalidad adicional del encargo | — |
| 7.15 | Funcionalidad adicional del encargo | — |
| 7.16 | Funcionalidad adicional del encargo | — |
| 7.17 | Funcionalidad adicional del encargo | — |
| 7.18 | Requisito técnico complementario | — |
| 7.19 | Requisito técnico complementario | — |
| 7.20 | Funcionalidad adicional del encargo | — |
| 7.21 | Funcionalidad adicional del encargo | — |
| 8.01 | Requerimiento municipal | M24 |
| 8.02 | Requisito técnico complementario | — |
| 8.03 | Requisito técnico complementario | — |
| 8.04 | Requerimiento municipal | M23 |
| 8.05 | Requisito técnico complementario | — |
| 8.06 | Requerimiento municipal | M26 |
| 8.07 | Requerimiento municipal | M25 |
| 8.08 | Requisito técnico complementario | — |
| 8.09 | Requerimiento municipal | M27 |
| 8.10 | Requisito técnico complementario | — |
| 8.11 | Requisito técnico complementario | — |
| 8.12 | Requisito técnico complementario | — |
| 8.13 | Requisito técnico complementario | — |
| 8.14 | Requisito técnico complementario | — |
| 8.15 | Requisito técnico complementario | — |
| 8.16 | Requerimiento municipal | M28 |
| 8.17 | Requisito técnico complementario | — |
| 8.18 | Requisito técnico complementario | — |
| 8.19 | Requisito técnico complementario | — |
| 8.20 | Requisito técnico complementario | — |
| 8.21 | Requisito técnico complementario | — |
| 8.22 | Requisito técnico complementario | — |
| 8.23 | Requisito técnico complementario | — |
| 8.24 | Requisito técnico complementario | — |
| 8.25 | Requisito técnico complementario | — |
| 8.26 | Requisito técnico complementario | — |
| 8.27 | Requisito técnico complementario | — |
| 8.28 | Requisito técnico complementario | — |
| 8.29 | Requisito técnico complementario | — |
| 8.30 | Requisito técnico complementario | — |
| 8.31 | Requisito técnico complementario | — |
| 8.32 | Requisito técnico complementario | — |
| 8.33 | Requisito técnico complementario | — |
| 8.34 | Requerimiento municipal | M29 |
| 8.35 | Requisito técnico complementario | — |
| 9.01 | Requerimiento municipal | M30 |
| 9.02 | Requerimiento municipal | M31 |
| 9.03 | Funcionalidad adicional del encargo | — |
| 9.04 | Funcionalidad adicional del encargo | — |
| 9.05 | Funcionalidad adicional del encargo | — |
| 9.06 | Funcionalidad adicional del encargo | — |
| 9.07 | Funcionalidad adicional del encargo | — |
| 9.08 | Funcionalidad adicional del encargo | — |
| 9.09 | Requerimiento municipal | M34 |
| 9.10 | Funcionalidad adicional del encargo | — |
| 9.11 | Requerimiento municipal | M33 |
| 9.12 | Funcionalidad adicional del encargo | — |
| 9.13 | Funcionalidad adicional del encargo | — |
| 9.14 | Requerimiento municipal | M35 |
| 9.15 | Funcionalidad adicional del encargo | — |
| 9.16 | Funcionalidad adicional del encargo | — |
| 9.17 | Funcionalidad adicional del encargo | — |
| 9.18 | Funcionalidad adicional del encargo | — |
| 10.01 | Funcionalidad adicional del encargo | — |
| 10.02 | Funcionalidad adicional del encargo | — |
| 10.03 | Funcionalidad adicional del encargo | — |
| 10.04 | Funcionalidad adicional del encargo | — |
| 10.05 | Requerimiento municipal | M36 |
| 10.06 | Funcionalidad adicional del encargo | — |
| 10.07 | Funcionalidad adicional del encargo | — |
| 10.08 | Funcionalidad adicional del encargo | — |
| 10.09 | Funcionalidad adicional del encargo | — |
| 10.10 | Funcionalidad adicional del encargo | — |
| 10.11 | Funcionalidad adicional del encargo | — |
| 10.12 | Funcionalidad adicional del encargo | — |
| 10.13 | Funcionalidad adicional del encargo | — |
| 10.14 | Funcionalidad adicional del encargo | — |
| 10.15 | Funcionalidad adicional del encargo | — |
| 10.16 | Funcionalidad adicional del encargo | — |
| 10.17 | Requerimiento municipal | M37 |
| 10.18 | Funcionalidad adicional del encargo | — |
| 10.19 | Funcionalidad adicional del encargo | — |
| 10.20 | Funcionalidad adicional del encargo | — |
| 11.01 | Funcionalidad adicional del encargo | — |
| 11.02 | Funcionalidad adicional del encargo | — |
| 11.03 | Funcionalidad adicional del encargo | — |
| 11.04 | Funcionalidad adicional del encargo | — |
| 11.05 | Funcionalidad adicional del encargo | — |
| 11.06 | Funcionalidad adicional del encargo | — |
| 11.07 | Funcionalidad adicional del encargo | — |
| 11.08 | Funcionalidad adicional del encargo | — |
| 11.09 | Funcionalidad adicional del encargo | — |
| 11.10 | Funcionalidad adicional del encargo | — |
| 11.11 | Funcionalidad adicional del encargo | — |
| 11.12 | Funcionalidad adicional del encargo | — |
| 11.13 | Funcionalidad adicional del encargo | — |
| 11.14 | Funcionalidad adicional del encargo | — |
| 11.15 | Funcionalidad adicional del encargo | — |
| 11.16 | Funcionalidad adicional del encargo | — |
| 11.17 | Funcionalidad adicional del encargo | — |
| 11.18 | Funcionalidad adicional del encargo | — |
| 11.19 | Funcionalidad adicional del encargo | — |
| 11.20 | Requisito técnico complementario | — |
| 11.21 | Funcionalidad adicional del encargo | — |
| 11.22 | Funcionalidad adicional del encargo | — |
| 12.01 | Funcionalidad adicional del encargo | — |
| 12.02 | Funcionalidad adicional del encargo | — |
| 12.03 | Funcionalidad adicional del encargo | — |
| 12.04 | Funcionalidad adicional del encargo | — |
| 12.05 | Funcionalidad adicional del encargo | — |
| 12.06 | Funcionalidad adicional del encargo | — |
| 12.07 | Funcionalidad adicional del encargo | — |
| 12.08 | Funcionalidad adicional del encargo | — |
| 12.09 | Funcionalidad adicional del encargo | — |
| 12.10 | Funcionalidad adicional del encargo | — |
| 12.11 | Funcionalidad adicional del encargo | — |
| 12.12 | Funcionalidad adicional del encargo | — |
| 12.13 | Requisito técnico complementario | — |
| 12.14 | Funcionalidad adicional del encargo | — |
| 12.15 | Funcionalidad adicional del encargo | — |
| 12.16 | Funcionalidad adicional del encargo | — |
| 12.17 | Funcionalidad adicional del encargo | — |
| 12.18 | Funcionalidad adicional del encargo | — |
| 12.19 | Funcionalidad adicional del encargo | — |
| 12.20 | Funcionalidad adicional del encargo | — |
| 12.21 | Funcionalidad adicional del encargo | — |
| 12.22 | Requisito técnico complementario | — |
| 12.23 | Funcionalidad adicional del encargo | — |
| 13.01 | Requerimiento municipal | M38 |
| 13.02 | Funcionalidad adicional del encargo | — |
| 13.03 | Requerimiento municipal | M39, M42 |
| 13.04 | Funcionalidad adicional del encargo | — |
| 13.05 | Funcionalidad adicional del encargo | — |
| 13.06 | Funcionalidad adicional del encargo | — |
| 13.07 | Funcionalidad adicional del encargo | — |
| 13.08 | Requerimiento municipal | M41 |
| 13.09 | Requerimiento municipal | M42 |
| 13.10 | Funcionalidad adicional del encargo | — |
| 13.11 | Requerimiento municipal | M43 |
| 13.12 | Funcionalidad adicional del encargo | — |
| 13.13 | Funcionalidad adicional del encargo | — |
| 13.14 | Funcionalidad adicional del encargo | — |
| 13.15 | Funcionalidad adicional del encargo | — |
| 13.16 | Funcionalidad adicional del encargo | — |
| 13.17 | Funcionalidad adicional del encargo | — |
| 13.18 | Funcionalidad adicional del encargo | — |
| 13.19 | Funcionalidad adicional del encargo | — |
| 13.20 | Requerimiento municipal | M41 |
| 13.21 | Funcionalidad adicional del encargo | — |
| 13.22 | Funcionalidad adicional del encargo | — |
| 13.23 | Funcionalidad adicional del encargo | — |
| 13.24 | Funcionalidad adicional del encargo | — |
| 13.25 | Funcionalidad adicional del encargo | — |
| 13.26 | Funcionalidad adicional del encargo | — |
| 13.27 | Funcionalidad adicional del encargo | — |
| 13.28 | Funcionalidad adicional del encargo | — |
| 13.29 | Funcionalidad adicional del encargo | — |
| 13.30 | Funcionalidad adicional del encargo | — |
| 13.31 | Funcionalidad adicional del encargo | — |
| 14.01 | Requerimiento municipal | M40 |
| 14.02 | Funcionalidad adicional del encargo | — |
| 14.03 | Funcionalidad adicional del encargo | — |
| 14.04 | Funcionalidad adicional del encargo | — |
| 14.05 | Funcionalidad adicional del encargo | — |
| 14.06 | Funcionalidad adicional del encargo | — |
| 14.07 | Requisito técnico complementario | — |
| 14.08 | Funcionalidad adicional del encargo | — |
| 14.09 | Funcionalidad adicional del encargo | — |
| 14.10 | Funcionalidad adicional del encargo | — |
| 14.11 | Funcionalidad adicional del encargo | — |
| 14.12 | Funcionalidad adicional del encargo | — |
| 14.13 | Requisito técnico complementario | — |
| 15.01 | Requerimiento municipal | M45 |
| 15.02 | Requerimiento municipal | M46 |
| 15.03 | Funcionalidad adicional del encargo | — |
| 15.04 | Requerimiento municipal | M47 |
| 15.05 | Requerimiento municipal | M48 |
| 15.06 | Funcionalidad adicional del encargo | — |
| 15.07 | Funcionalidad adicional del encargo | — |
| 15.08 | Funcionalidad adicional del encargo | — |
| 15.09 | Funcionalidad adicional del encargo | — |
| 15.10 | Funcionalidad adicional del encargo | — |
| 15.11 | Funcionalidad adicional del encargo | — |
| 15.12 | Funcionalidad adicional del encargo | — |
| 15.13 | Funcionalidad adicional del encargo | — |
| 15.14 | Requerimiento municipal | M49 |
| 15.15 | Requerimiento municipal | M50 |
| 15.16 | Funcionalidad adicional del encargo | — |
| 15.17 | Funcionalidad adicional del encargo | — |
| 15.18 | Requerimiento municipal | M51 |
| 15.19 | Funcionalidad adicional del encargo | — |
| 15.20 | Requerimiento municipal | M53 |
| 15.21 | Requerimiento municipal | M52 |
| 15.22 | Funcionalidad adicional del encargo | — |
| 15.23 | Funcionalidad adicional del encargo | — |
| 15.24 | Requisito técnico complementario | — |
| 15.25 | Funcionalidad adicional del encargo | — |
| 15.26 | Funcionalidad adicional del encargo | — |
| 15.27 | Funcionalidad adicional del encargo | — |
| 15.28 | Funcionalidad adicional del encargo | — |
| 15.29 | Funcionalidad adicional del encargo | — |
| 15.30 | Funcionalidad adicional del encargo | — |
| 15.31 | Funcionalidad adicional del encargo | — |
| 15.32 | Funcionalidad adicional del encargo | — |
| 15.33 | Funcionalidad adicional del encargo | — |
| 15.34 | Funcionalidad adicional del encargo | — |
| 15.35 | Funcionalidad adicional del encargo | — |
| 15.36 | Funcionalidad adicional del encargo | — |
| 15.37 | Requisito técnico complementario | — |
| 15.38 | Funcionalidad adicional del encargo | — |
| 15.39 | Funcionalidad adicional del encargo | — |
| 15.40 | Funcionalidad adicional del encargo | — |
| 16.01 | Funcionalidad adicional del encargo | — |
| 16.02 | Funcionalidad adicional del encargo | — |
| 16.03 | Funcionalidad adicional del encargo | — |
| 16.04 | Funcionalidad adicional del encargo | — |
| 16.05 | Funcionalidad adicional del encargo | — |
| 16.06 | Funcionalidad adicional del encargo | — |
| 16.07 | Funcionalidad adicional del encargo | — |
| 16.08 | Funcionalidad adicional del encargo | — |
| 16.09 | Funcionalidad adicional del encargo | — |
| 16.10 | Funcionalidad adicional del encargo | — |
| 16.11 | Funcionalidad adicional del encargo | — |
| 16.12 | Funcionalidad adicional del encargo | — |
| 16.13 | Funcionalidad adicional del encargo | — |
| 16.14 | Funcionalidad adicional del encargo | — |
| 16.15 | Funcionalidad adicional del encargo | — |
| 16.16 | Funcionalidad adicional del encargo | — |
| 17.01 | Requisito técnico complementario | — |
| 17.02 | Requisito técnico complementario | — |
| 17.03 | Requisito técnico complementario | — |
| 17.04 | Requisito técnico complementario | — |
| 17.05 | Requisito técnico complementario | — |
| 17.06 | Requisito técnico complementario | — |
| 17.07 | Requisito técnico complementario | — |
| 17.08 | Requisito técnico complementario | — |
| 17.09 | Requisito técnico complementario | — |
| 17.10 | Requisito técnico complementario | — |
| 17.11 | Requisito técnico complementario | — |
| 17.12 | Requisito técnico complementario | — |
| 17.13 | Requisito técnico complementario | — |
| 18.01 | Requisito técnico complementario | — |
| 18.02 | Requisito técnico complementario | — |
| 18.03 | Requisito técnico complementario | — |
| 18.04 | Requisito técnico complementario | — |
| 18.05 | Requisito técnico complementario | — |
| 18.06 | Requisito técnico complementario | — |
| 18.07 | Requisito técnico complementario | — |
| 18.08 | Requisito técnico complementario | — |
| 18.09 | Requisito técnico complementario | — |
| 18.10 | Requisito técnico complementario | — |
| 18.11 | Requisito técnico complementario | — |
| 18.12 | Requisito técnico complementario | — |
| 18.13 | Requisito técnico complementario | — |
| 18.14 | Requisito técnico complementario | — |
| 18.15 | Requisito técnico complementario | — |
| 18.16 | Requisito técnico complementario | — |
| 18.17 | Requisito técnico complementario | — |
| 18.18 | Infraestructura | — |
| 18.19 | Infraestructura | — |
| 18.20 | Requisito técnico complementario | — |
| 18.21 | Requisito técnico complementario | — |
| 18.22 | Requisito técnico complementario | — |
| 18.23 | Requisito técnico complementario | — |
| 18.24 | Requisito técnico complementario | — |
| 19.01 | Prueba pendiente | — |
| 19.02 | Prueba pendiente | — |
| 19.03 | Prueba pendiente | — |
| 19.04 | Prueba pendiente | — |
| 19.05 | Prueba pendiente | — |
| 19.06 | Prueba pendiente | — |
| 19.07 | Prueba pendiente | — |
| 19.08 | Prueba pendiente | — |
| 19.09 | Prueba pendiente | — |
| 19.10 | Prueba pendiente | — |
| 19.11 | Prueba pendiente | — |
| 19.12 | Prueba pendiente | — |
| 19.13 | Prueba pendiente | — |
| 19.14 | Prueba pendiente | — |
| 19.15 | Prueba pendiente | — |
| 19.16 | Prueba pendiente | — |
| 19.17 | Prueba pendiente | — |
| 19.18 | Prueba pendiente | — |
| 20.01 | Requisito técnico complementario | — |
| 20.02 | Requisito técnico complementario | — |
| 20.03 | Requisito técnico complementario | — |
| 20.04 | Requisito técnico complementario | — |
| 20.05 | Requisito técnico complementario | — |
| 20.06 | Requisito técnico complementario | — |
| 20.07 | Requisito técnico complementario | — |
| 20.08 | Requisito técnico complementario | — |
| 20.09 | Requisito técnico complementario | — |
| 21.01 | Prueba pendiente | — |
| 21.02 | Prueba pendiente | — |
| 21.03 | Prueba pendiente | — |
| 21.04 | Prueba pendiente | — |
| 21.05 | Prueba pendiente | — |
| 21.06 | Prueba pendiente | — |
| 21.07 | Prueba pendiente | — |
| 21.08 | Prueba pendiente | — |
| 21.09 | Prueba pendiente | — |
| 21.10 | Prueba pendiente | — |
| 21.11 | Prueba pendiente | — |
| 21.12 | Prueba pendiente | — |
| 21.13 | Prueba pendiente | — |
| 21.14 | Prueba pendiente | — |
| 21.15 | Prueba pendiente | — |
| 21.16 | Prueba pendiente | — |
| 21.17 | Prueba pendiente | — |
| 21.18 | Prueba pendiente | — |
| 21.19 | Prueba pendiente | — |
| 21.20 | Prueba pendiente | — |
| 21.21 | Prueba pendiente | — |
| 21.22 | Prueba pendiente | — |
| 21.23 | Prueba pendiente | — |
| 21.24 | Prueba pendiente | — |
| 21.25 | Prueba pendiente | — |
| 21.26 | Prueba pendiente | — |
| 21.27 | Prueba pendiente | — |
| 21.28 | Prueba pendiente | — |
| 21.29 | Prueba pendiente | — |
| 21.30 | Prueba pendiente | — |
| 21.31 | Prueba pendiente | — |
| 21.32 | Prueba pendiente | — |
| 21.33 | Prueba pendiente | — |
| 21.34 | Prueba pendiente | — |
| 22.01 | Infraestructura | — |
| 22.02 | Infraestructura | — |
| 22.03 | Infraestructura | — |
| 22.04 | Infraestructura | — |
| 22.05 | Infraestructura | — |
| 22.06 | Infraestructura | — |
| 22.07 | Infraestructura | — |
| 22.08 | Infraestructura | — |
| 22.09 | Infraestructura | — |
| 22.10 | Infraestructura | — |
| 22.11 | Infraestructura | — |
| 22.12 | Infraestructura | — |
| 22.13 | Infraestructura | — |
| 22.14 | Infraestructura | — |
| 22.15 | Infraestructura | — |
| 23.01 | Control de proceso | — |
| 23.02 | Control de proceso | — |
| 23.03 | Control de proceso | — |
| 23.04 | Control de proceso | — |
| 23.05 | Control de proceso | — |
| 23.06 | Control de proceso | — |
| 23.07 | Control de proceso | — |
| 23.08 | Control de proceso | — |
| 23.09 | Control de proceso | — |
| 23.10 | Control de proceso | — |
| 23.11 | Control de proceso | — |
| 23.12 | Control de proceso | — |
| 23.13 | Control de proceso | — |
| 23.14 | Control de proceso | — |
| 23.15 | Control de proceso | — |
| 23.16 | Control de proceso | — |
| 23.17 | Control de proceso | — |
| 23.18 | Control de proceso | — |
| 23.19 | Control de proceso | — |
| 24.01 | Control de proceso | — |
| 24.02 | Control de proceso | — |
| 24.03 | Control de proceso | — |
| 24.04 | Control de proceso | — |
| 24.05 | Control de proceso | — |
| 24.06 | Control de proceso | — |
| 24.07 | Control de proceso | — |
| 24.08 | Control de proceso | — |
| 24.09 | Control de proceso | — |
| 24.10 | Control de proceso | — |
| 24.11 | Control de proceso | — |
| 24.12 | Control de proceso | — |
| 25.01 | Control de proceso | — |
| 25.02 | Control de proceso | — |
| 25.03 | Control de proceso | — |
| 25.04 | Control de proceso | — |
| 25.05 | Control de proceso | — |
| 25.06 | Control de proceso | — |
| 25.07 | Control de proceso | — |
| 25.08 | Control de proceso | — |
| 25.09 | Control de proceso | — |
| 25.10 | Control de proceso | — |
| 25.11 | Control de proceso | — |
| 25.12 | Control de proceso | — |
| 25.13 | Control de proceso | — |
| 25.14 | Control de proceso | — |
| 25.15 | Control de proceso | — |
| 25.16 | Control de proceso | — |
| 25.17 | Control de proceso | — |
| 26.01 | Control de proceso | — |
| 26.02 | Control de proceso | — |
| 26.03 | Control de proceso | — |
| 26.04 | Control de proceso | — |
| 26.05 | Control de proceso | — |
| 26.06 | Control de proceso | — |
| 26.07 | Control de proceso | — |
| 26.08 | Control de proceso | — |
| 26.09 | Control de proceso | — |
| 26.10 | Control de proceso | — |
| 26.11 | Control de proceso | — |
| 26.12 | Control de proceso | — |
| 27.01 | Control de proceso | — |
| 27.02 | Control de proceso | — |
| 27.03 | Control de proceso | — |
| 27.04 | Control de proceso | — |
| 27.05 | Control de proceso | — |
| 27.06 | Control de proceso | — |
| 27.07 | Control de proceso | — |
| 27.08 | Control de proceso | — |
| 27.09 | Control de proceso | — |
| 27.10 | Control de proceso | — |
| 27.11 | Control de proceso | — |
| 27.12 | Control de proceso | — |
| 27.13 | Control de proceso | — |
| 27.14 | Control de proceso | — |
| 27.15 | Control de proceso | — |
| 27.16 | Control de proceso | — |
| 27.17 | Control de proceso | — |


## Resultado posterior a E3.2

El indicador funcional municipal queda en **33/53 (62,3 %)** en el entorno desechable. De los 20 restantes, nueve están parciales y once tienen una brecha. La clasificación inicial del cotejo y los 532 IDs se conservan para comparar el avance. [Informe y pruebas de E3.2](territorios-organizaciones-e3-2.md)

| ID municipal | Resultado E3.2 | Evidencia o trabajo pendiente |
| --- | --- | --- |
| M01 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M02 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M03 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M04 | Cumple en desechable | MunicipalOrganizationTest y ensayo de migración conservadora con PostgreSQL. |
| M05 | Cumple en desechable | MunicipalOrganizationTest y ensayo de migración conservadora con PostgreSQL. |
| M06 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M07 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M08 | Cumple parcialmente | El formulario municipal incluye sexo; queda por completar el recorrido del Encargado. |
| M09 | Cumple parcialmente | Se calcula la edad de campaña. E3.3 habilitará cero años y unificará la referencia. |
| M10 | No cumple | Implementar rangos y cero años en E3.3. |
| M11 | No cumple | Implementar rangos y cero años en E3.3. |
| M12 | No cumple | Implementar rangos y cero años en E3.3. |
| M13 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M14 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M15 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M16 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M17 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M18 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M19 | Cumple parcialmente | Las pruebas cubren coincidencias y revisión actuales; falta el flujo municipal completo. |
| M20 | Cumple parcialmente | Se verificó una respuesta privada para coincidencias externas y el modelo admite ambos tipos. Queda la resolución municipal centralizada. |
| M21 | No cumple | Implementar validación municipal y observaciones en E3.3. |
| M22 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M23 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M24 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M25 | Cumple en desechable | MunicipalOrganizationTest y ensayo de migración conservadora con PostgreSQL. |
| M26 | Cumple en desechable | MunicipalOrganizationTest y ensayo de migración conservadora con PostgreSQL. |
| M27 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M28 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M29 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M30 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M31 | Cumple en desechable | Suite completa de Laravel, RutProtectionServiceTest y pruebas de acceso, campañas e inscripciones sobre PostgreSQL. |
| M32 | No cumple | Implementar validación municipal y observaciones en E3.3. |
| M33 | Cumple parcialmente | Existe revisión de coincidencias. Queda la nueva cola municipal y el historial E3.3. |
| M34 | Cumple en desechable | Chrome DevTools autenticado y flujo de inscripción de Encargado, CampaignManagementTest y MunicipalOrganizationTest. |
| M35 | Cumple en desechable | ReportingTest y pruebas de inventario y entregas sobre PostgreSQL. |
| M36 | Cumple parcialmente | El panel dispone de datos de registro e inventario. Queda la matriz de demanda validada. |
| M37 | No cumple | Construir matriz de planificación en E3.4. |
| M38 | Cumple en desechable | DeliveryWorkflowIntegrationTest y ruta del Entregador en Chrome. |
| M39 | Cumple en desechable | DeliveryWorkflowIntegrationTest y ruta del Entregador en Chrome. |
| M40 | No cumple | Implementar QR en E3.5. |
| M41 | Cumple en desechable | DeliveryWorkflowIntegrationTest y ruta del Entregador en Chrome. |
| M42 | Cumple en desechable | DeliveryWorkflowIntegrationTest y ruta del Entregador en Chrome. |
| M43 | Cumple en desechable | DeliveryWorkflowIntegrationTest y ruta del Entregador en Chrome. |
| M44 | Cumple parcialmente | Los controles de inscripción y entrega protegen el flujo activo por registro. E3.3 debe cubrir la identidad canónica cuando haya registros potencialmente distintos. |
| M45 | Cumple en desechable | ReportingTest y pruebas de inventario y entregas sobre PostgreSQL. |
| M46 | No cumple | Completar agrupación o conciliación en E3.6. |
| M47 | No cumple | Completar agrupación o conciliación en E3.6. |
| M48 | No cumple | Completar agrupación o conciliación en E3.6. |
| M49 | Cumple en desechable | ReportingTest y pruebas de inventario y entregas sobre PostgreSQL. |
| M50 | Cumple en desechable | ReportingTest y pruebas de inventario y entregas sobre PostgreSQL. |
| M51 | Cumple parcialmente | El panel agrega por día. Queda verificar periodos y la frontera temporal local para rendición. |
| M52 | Cumple parcialmente | El XLSX real se probó en PHPUnit. Queda la extracción completa sobre 10.000 filas. |
| M53 | No cumple | Completar agrupación o conciliación en E3.6. |

### Filas E3.1 afectadas por la estructura

| Requisito trazado | Evidencia de E3.2 |
| --- | --- |
| Territorios y puntos | `SectorController.php:20,47,65` y `DeliveryPointController.php:19–43`. `MunicipalOrganizationTest` comprobó estadísticas, puntos programados e históricos y territorio vacío. |
| Organizaciones separadas y usuarios | `OrganizationController.php`, `2026_12_01_000001_create_participating_organizations.php` y `routes/api.php:82–90`. Comprobadas integridad, historial, alta, edición y adscripción reversible. |
| Ámbito y privacidad | `CampaignRegistration.php:42`, `CampaignRegistrationController.php:106–114,178–194,233–251` y el ámbito de solicitudes. Comprobadas manipulación de IDs, acceso cruzado y respuesta genérica sin datos de otra organización. |
| Reproducción del selector | Chrome confirmó que los puntos históricos aparecen deshabilitados con su estado de programación y que el cambio consecutivo de territorio elimina los resultados anteriores. |
| Conservación y despliegue | Ensayo de PostgreSQL desechable preservó las huellas de seis filas. Sigue pendiente la actualización autorizada de la demo, con catálogo y adscripciones identificados por la municipalidad. |



## Resultado posterior a E3.3

El indicador de verificación funcional municipal queda en **46/53 (86,8 %)** en entornos desechables. Se conservan los 532 IDs de E3.1, el denominador de 53 requisitos del documento original y los resultados de E3.2. La etapa añade trece verificaciones, acreditadas en la tabla. La demostración sigue con su esquema anterior. La instalación persistente y la disponibilidad en producción se validarán en sus etapas autorizadas. [Informe y pruebas de E3.3](registro-validacion-duplicados-e3-3.md)

| ID municipal | Resultado E3.3 | Evidencia |
| --- | --- | --- |
| M08 | Cumple en desechable | Registro de sexo en ambas interfaces, exportación y comprobación de las tres categorías en PostgreSQL. |
| M09 | Cumple en desechable | Referencia de campaña conservada y comprobada en el registro, la consulta y el reporte. |
| M10 | Cumple en desechable | Prueba de recién nacido y límite superior de tres años. |
| M11 | Cumple en desechable | Pruebas de cuatro y siete años, incluida fecha del 29 de febrero. |
| M12 | Cumple en desechable | Pruebas de ocho y diez años y rechazo de once. |
| M19 | Cumple en desechable | Comparación por HMAC y coincidencias centralizadas por nombre y fecha de nacimiento. |
| M20 | Cumple en desechable | Prueba de Junta de Vecinos y jardín infantil de distinto territorio, con respuesta de coincidencia sin datos de terceros. |
| M21 | Cumple en desechable | Estado observado independiente, motivo obligatorio y bloqueo posterior a una reserva. |
| M32 | Cumple en desechable | Validación individual en PHPUnit y Chrome, con historial y permiso municipal. |
| M33 | Cumple en desechable | Resolución justificada y conservación de ambas identidades en las pruebas. |
| M44 | Cumple en desechable | La restricción PostgreSQL rechazó una segunda entrega en otra inscripción para la identidad canónica. La identificación sin RUT depende de una revisión humana correcta. |
| M47 | Cumple en desechable | Agrupación por bandas y coherencia con el informe de inscripciones. |
| M48 | Cumple en desechable | Agrupación de Femenino, Masculino y Sin informar comprobada sobre la campaña sintética. |

Los 33 requisitos previamente verificados mantienen su estado tras la regresión de E3.3. Los siguientes siete mantienen trabajo pendiente.

| ID | Resultado | Trabajo pendiente |
| --- | --- | --- |
| M36 | Cumple parcialmente | Estimar demanda validada y conciliarla con stock, reservas y entregas. |
| M37 | No cumple | Matriz de planificación por sexo y banda para licitación. |
| M40 | No cumple | Lectura QR como parte del flujo municipal de entrega. |
| M46 | No cumple | Reportes agregados por Junta de Vecinos. |
| M51 | Cumple parcialmente | Validar series temporales y el cierre municipal de periodos. |
| M52 | Cumple parcialmente | Completar la exportación segura para campañas que exceden 10.000 filas. |
| M53 | No cumple | Rendición final conciliada. |



## Resultado posterior a E3.4

Se verificaron **50/53 requisitos municipales (94,3 %)** en PostgreSQL desechable. Se conservan los 532 criterios de auditoría y el denominador de 53 requisitos originales. Las verificaciones corresponden al código principal en pruebas locales. La demostración persistente conserva su versión. El indicador de disponibilidad en producción queda pendiente de su propia validación. [Informe E3.4 y resultados](gestion-planificacion-municipal-e3-4.md)

| ID municipal | Resultado E3.4 | Evidencia |
| --- | --- | --- |
| M36 | Cumple en desechable | Demanda preliminar y validada, conciliación de stock y prueba de déficit con resultados independientes. |
| M37 | Cumple en desechable | Matriz por edad y sexo. Comprobación de subtotal, históricos y XLSX para planificación. |
| M46 | Cumple en desechable | Comparación de Juntas de Vecinos, jardines infantiles y otras organizaciones en tablas y exportación. |
| M51 | Cumple en desechable | Series de inscripción y entrega del día civil chileno, con verificación de la frontera de medianoche y de filtros en pruebas. |

Se mantienen las 46 verificaciones previas. El XLSX agregado para licitación ya funciona. Quedan pendientes M40 para QR, M52 para la exportación detallada de más de 10.000 filas y M53 para la rendición conciliada.

## Verificación funcional E3.5

**51 de 53 requisitos funcionales verificados (96,2 %) en entornos desechables.** Se conservan las 50 verificaciones de E3.4, los 532 identificadores de auditoría y los 53 requisitos del acta municipal.

| ID | Estado E3.5 | Evidencia y alcance |
| --- | --- | --- |
| M40 | Verificado en desechable | Chrome DevTools generó la constancia y el PDF, leyó con cámara simulada el QR de la constancia mediante el worker local y completó entrega con firma y búsqueda manual disponible. PHPUnit verificó formato, ámbito, revisión, reserva, privacidad y una entrega efectiva bajo concurrencia. Corresponde a los controles 13.31, 14.01 a 14.13 y 21.17. |
| M52 | Pendiente de E3.6 | Exportación detallada superior a 10.000 registros. |
| M53 | Pendiente de E3.6 | Rendición municipal final conciliada. |

La operación sobre una constancia impresa en papel, la cámara de un teléfono y la firma en una pantalla táctil física quedan pendientes de prueba. La instalación persistente y el funcionamiento en producción quedan pendientes de su validación correspondiente. [Resultados y procedimiento físico E3.5](entregas-firma-qr-e3-5.md)

## Verificación funcional E3.6

**53 de 53 requisitos funcionales municipales verificados (100 %) en entornos desechables.** Se mantienen las 51 verificaciones anteriores y los 532 identificadores de auditoría.

| ID | Estado E3.6 | Evidencia |
| --- | --- | --- |
| M52 | Verificado en desechable | XLSX con 0, 1, 9.999, 10.000, 10.001 y 13.500 registros verificados mediante lectura independiente, filtros, orden estable e identificadores completos. |
| M53 | Verificado en desechable | Rendición autenticada con 15 hojas, alcance compartido de inventario, desglose territorial y demográfico, conciliación y advertencias. Se verificaron diferencias sintéticas, un XLSX de 13.500 beneficiarios y el aislamiento de la instantánea frente a una escritura. |

El indicador cubre el acta municipal en el entorno ensayado. La aceptación institucional, el formato de Contraloría, la instalación persistente, la verificación física y la seguridad y disponibilidad de producción requieren sus propias validaciones. [Resultados y ejemplos E3.6](reportes-excel-rendicion-e3-6.md)

## Revisión de los 532 criterios en E3.7

Se conserva el indicador independiente de **53 de 53 requisitos funcionales (100 %) en entornos desechables**. Este índice clasifica los criterios de auditoría y conserva los enunciados originales. La evidencia histórica mantiene su alcance. Los casos reejecutados se vinculan a la regresión y a los cierres correspondientes. Los criterios con evidencia insuficiente permanecen parciales o pendientes. [Auditoría y resultados E3.7](auditoria-seguridad-rendimiento-e3-7.md)

| Clasificación | Cantidad |
| --- | ---: |
| Cumplido y verificado | 87 |
| Parcialmente cumplido | 286 |
| Pendiente | 139 |
| No aplicable | 0 |
| Dependiente de infraestructura | 9 |
| Dependiente de aceptación institucional | 10 |
| Dependiente de pruebas físicas | 1 |
| Total | 532 |

| ID | Clasificación revisada | Evidencia o límite |
| --- | --- | --- |
| 1.01 | Pendiente | Ficha G y alcance histórico E3.1 |
| 1.02 | Pendiente | Ficha G y alcance histórico E3.1 |
| 2.01 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 2.02 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 2.03 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 2.04 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 2.05 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 2.06 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 2.07 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 2.08 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 2.09 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 2.10 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 3.01 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.02 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.03 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.04 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.05 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.06 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.07 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.08 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.09 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.10 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 3.11 | Pendiente | Ficha G y alcance histórico E3.1 |
| 3.12 | Pendiente | Ficha G y alcance histórico E3.1 |
| 4.01 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.02 | Dependiente de aceptación institucional | Ficha O y alcance histórico E3.1 |
| 4.03 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.04 | Pendiente | Ficha O y alcance histórico E3.1 |
| 4.05 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 4.06 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.07 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.08 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.09 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.10 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.11 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.12 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.13 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.14 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.15 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.16 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.17 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.18 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.19 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.20 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.21 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.22 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.23 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.24 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.25 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.26 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.27 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.28 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.29 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.30 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.31 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.32 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.33 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.34 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.35 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.36 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.37 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.38 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 4.39 | Dependiente de aceptación institucional | Ficha O y alcance histórico E3.1 |
| 4.40 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 5.01 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.02 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.03 | Dependiente de aceptación institucional | Ficha T y alcance histórico E3.1 |
| 5.04 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.05 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.06 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.07 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.08 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.09 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.10 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 5.11 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.12 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.13 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.14 | Pendiente | Ficha O y alcance histórico E3.1 |
| 5.15 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.16 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 5.17 | Parcialmente cumplido | Ficha T y alcance histórico E3.1 |
| 6.01 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.02 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.03 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.04 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.05 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.06 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.07 | Pendiente | Ficha R y alcance histórico E3.1 |
| 6.08 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.09 | Pendiente | Ficha O y alcance histórico E3.1 |
| 6.10 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.11 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.12 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.13 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.14 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.15 | Pendiente | Ficha R y alcance histórico E3.1 |
| 6.16 | Pendiente | Ficha R y alcance histórico E3.1 |
| 6.17 | Pendiente | Ficha R y alcance histórico E3.1 |
| 6.18 | Pendiente | Ficha R y alcance histórico E3.1 |
| 6.19 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.20 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.21 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 6.22 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 7.01 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.02 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.03 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.04 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.05 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.06 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.07 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.08 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.09 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.10 | Dependiente de aceptación institucional | Ficha V y alcance histórico E3.1 |
| 7.11 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.12 | Dependiente de aceptación institucional | Ficha V y alcance histórico E3.1 |
| 7.13 | Dependiente de aceptación institucional | Ficha V y alcance histórico E3.1 |
| 7.14 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.15 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.16 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.17 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.18 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.19 | Parcialmente cumplido | Ficha V y alcance histórico E3.1 |
| 7.20 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 7.21 | Dependiente de aceptación institucional | Ficha V y alcance histórico E3.1 |
| 8.01 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.02 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.03 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.04 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.05 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.06 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.07 | Pendiente | Ficha O y alcance histórico E3.1 |
| 8.08 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.09 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.10 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.11 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.12 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.13 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.14 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.15 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.16 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.17 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.18 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.19 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.20 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.21 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.22 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.23 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.24 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.25 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.26 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.27 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.28 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.29 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.30 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.31 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.32 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.33 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.34 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 8.35 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 9.01 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.02 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.03 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.04 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.05 | Pendiente | Ficha O y alcance histórico E3.1 |
| 9.06 | Pendiente | Ficha O y alcance histórico E3.1 |
| 9.07 | Pendiente | Ficha P y alcance histórico E3.1 |
| 9.08 | Pendiente | Ficha P y alcance histórico E3.1 |
| 9.09 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.10 | Pendiente | Ficha V y alcance histórico E3.1 |
| 9.11 | Pendiente | Ficha V y alcance histórico E3.1 |
| 9.12 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.13 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.14 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.15 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.16 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.17 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 9.18 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.01 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.02 | Pendiente | Ficha P y alcance histórico E3.1 |
| 10.03 | Pendiente | Ficha P y alcance histórico E3.1 |
| 10.04 | Pendiente | Ficha P y alcance histórico E3.1 |
| 10.05 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.06 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.07 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.08 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.09 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.10 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.11 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.12 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.13 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.14 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.15 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 10.16 | Pendiente | Ficha R y alcance histórico E3.1 |
| 10.17 | Pendiente | Ficha R y alcance histórico E3.1 |
| 10.18 | Pendiente | Ficha P y alcance histórico E3.1 |
| 10.19 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 10.20 | Pendiente | Ficha P y alcance histórico E3.1 |
| 11.01 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.02 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.03 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.04 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.05 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.06 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.07 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.08 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.09 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.10 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.11 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.12 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.13 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.14 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.15 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.16 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.17 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.18 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.19 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 11.20 | Dependiente de aceptación institucional | Ficha I y alcance histórico E3.1 |
| 11.21 | Dependiente de aceptación institucional | Ficha I y alcance histórico E3.1 |
| 11.22 | Parcialmente cumplido | Ficha I y alcance histórico E3.1 |
| 12.01 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.02 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.03 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.04 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.05 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.06 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.07 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.08 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.09 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.10 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.11 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.12 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.13 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.14 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.15 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.16 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.17 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.18 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.19 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.20 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.21 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.22 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 12.23 | Parcialmente cumplido | Ficha C y alcance histórico E3.1 |
| 13.01 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.02 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.03 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.04 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.05 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.06 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.07 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.08 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.09 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.10 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.11 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.12 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.13 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.14 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.15 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.16 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.17 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.18 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.19 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.20 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.21 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.22 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.23 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.24 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.25 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.26 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.27 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.28 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.29 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.30 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 13.31 | Parcialmente cumplido | Ficha D y alcance histórico E3.1 |
| 14.01 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.02 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.03 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.04 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.05 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.06 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.07 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.08 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.09 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.10 | Dependiente de pruebas físicas | Chrome verificó cámara simulada y alternativa manual. Falta teléfono físico. |
| 14.11 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 14.12 | Cumplido y verificado | Requisitos de contexto seguro documentados en E3.5 y E3.7. |
| 14.13 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 15.01 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.02 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.03 | Pendiente | Ficha O y alcance histórico E3.1 |
| 15.04 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.05 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.06 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.07 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.08 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.09 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.10 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.11 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.12 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.13 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.14 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.15 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.16 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.17 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.18 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.19 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.20 | Pendiente | Ficha P y alcance histórico E3.1 |
| 15.21 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.22 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.23 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.24 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.25 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.26 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.27 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.28 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.29 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.30 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.31 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.32 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.33 | Pendiente | Ficha P y alcance histórico E3.1 |
| 15.34 | Pendiente | Ficha P y alcance histórico E3.1 |
| 15.35 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.36 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.37 | Pendiente | Ficha P y alcance histórico E3.1 |
| 15.38 | Pendiente | Ficha P y alcance histórico E3.1 |
| 15.39 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 15.40 | Dependiente de aceptación institucional | Ficha P y alcance histórico E3.1 |
| 16.01 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.02 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.03 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.04 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.05 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.06 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.07 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.08 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.09 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.10 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.11 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.12 | Pendiente | Ficha O y alcance histórico E3.1 |
| 16.13 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.14 | Pendiente | Ficha P y alcance histórico E3.1 |
| 16.15 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 16.16 | Parcialmente cumplido | Ficha P y alcance histórico E3.1 |
| 17.01 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.02 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.03 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.04 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.05 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.06 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.07 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.08 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.09 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.10 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.11 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.12 | Pendiente | Ficha B y alcance histórico E3.1 |
| 17.13 | Pendiente | Ficha B y alcance histórico E3.1 |
| 18.01 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 18.02 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 18.03 | Parcialmente cumplido | Ficha R y alcance histórico E3.1 |
| 18.04 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.05 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.06 | Pendiente | Ficha B y alcance histórico E3.1 |
| 18.07 | Pendiente | Ficha B y alcance histórico E3.1 |
| 18.08 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 18.09 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 18.10 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.11 | Cumplido y verificado | MunicipalOrganizationTest, informe E3.2 y datos sintéticos E3.7 |
| 18.12 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.13 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.14 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.15 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.16 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.17 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 18.18 | Dependiente de infraestructura | Ficha B y alcance histórico E3.1 |
| 18.19 | Dependiente de infraestructura | Ficha B y alcance histórico E3.1 |
| 18.20 | Parcialmente cumplido | Ficha A y alcance histórico E3.1 |
| 18.21 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.22 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.23 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 18.24 | Parcialmente cumplido | Ficha B y alcance histórico E3.1 |
| 19.01 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.02 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.03 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.04 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.05 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.06 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.07 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.08 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.09 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.10 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.11 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.12 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.13 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.14 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.15 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.16 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.17 | Pendiente | Ficha X y alcance histórico E3.1 |
| 19.18 | Pendiente | Ficha X y alcance histórico E3.1 |
| 20.01 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.02 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.03 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.04 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.05 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.06 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.07 | Cumplido y verificado | Ficha S y alcance histórico E3.1 |
| 20.08 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 20.09 | Parcialmente cumplido | Ficha S y alcance histórico E3.1 |
| 21.01 | Pendiente | Ficha X y alcance histórico E3.1 |
| 21.02 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.03 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.04 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.05 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.06 | Pendiente | Ficha X y alcance histórico E3.1 |
| 21.07 | Pendiente | Ficha X y alcance histórico E3.1 |
| 21.08 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.09 | Pendiente | Ficha X y alcance histórico E3.1 |
| 21.10 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.11 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.12 | Pendiente | Ficha X y alcance histórico E3.1 |
| 21.13 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.14 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.15 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.16 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.17 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.18 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.19 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.20 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.21 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.22 | Cumplido y verificado | ReportingTest, carga y cierre E3.6 |
| 21.23 | Cumplido y verificado | ReportingTest, carga y cierre E3.6 |
| 21.24 | Cumplido y verificado | ReportingTest, carga y cierre E3.6 |
| 21.25 | Parcialmente cumplido | E3.7 local y limitaciones del informe |
| 21.26 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.27 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.28 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.29 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.30 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.31 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.32 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 21.33 | Cumplido y verificado | Regresión E3.7 y fichas del área |
| 21.34 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 22.01 | Pendiente | Ficha X y alcance histórico E3.1 |
| 22.02 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.03 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.04 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.05 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.06 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.07 | Pendiente | Ficha X y alcance histórico E3.1 |
| 22.08 | Pendiente | Ficha X y alcance histórico E3.1 |
| 22.09 | Pendiente | Ficha X y alcance histórico E3.1 |
| 22.10 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.11 | Dependiente de infraestructura | Ficha X y alcance histórico E3.1 |
| 22.12 | Pendiente | Ficha X y alcance histórico E3.1 |
| 22.13 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 22.14 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 22.15 | Pendiente | Ficha X y alcance histórico E3.1 |
| 23.01 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.02 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.03 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.04 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.05 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.06 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.07 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.08 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.09 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.10 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.11 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.12 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.13 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 23.14 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.15 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.16 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.17 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.18 | Pendiente | Ficha G y alcance histórico E3.1 |
| 23.19 | Pendiente | Ficha G y alcance histórico E3.1 |
| 24.01 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 24.02 | Cumplido y verificado | Informe E3.2 y MunicipalOrganizationTest |
| 24.03 | Cumplido y verificado | Informe E3.3 y MunicipalRegistrationReviewTest |
| 24.04 | Cumplido y verificado | Informe E3.4 y MunicipalPlanningTest |
| 24.05 | Cumplido y verificado | Chrome y verificación E3.5/E3.7 |
| 24.06 | Cumplido y verificado | ReportingTest, carga y cierre E3.6 |
| 24.07 | Parcialmente cumplido | E3.7 local y limitaciones del informe |
| 24.08 | Pendiente | Ficha G y alcance histórico E3.1 |
| 24.09 | Pendiente | Ficha G y alcance histórico E3.1 |
| 24.10 | Pendiente | Ficha G y alcance histórico E3.1 |
| 24.11 | Pendiente | Ficha G y alcance histórico E3.1 |
| 24.12 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.01 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 25.02 | Cumplido y verificado | Ficha G y alcance histórico E3.1 |
| 25.03 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.04 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.05 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.06 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.07 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.08 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.09 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.10 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.11 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.12 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.13 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.14 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.15 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.16 | Pendiente | Ficha G y alcance histórico E3.1 |
| 25.17 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.01 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.02 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.03 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.04 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.05 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.06 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.07 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.08 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.09 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.10 | Pendiente | Ficha G y alcance histórico E3.1 |
| 26.11 | Cumplido y verificado | Limitaciones de dispositivos físicos, pruebas y alojamiento en el informe E3.7. |
| 26.12 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.01 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.02 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.03 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.04 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.05 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.06 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.07 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.08 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.09 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.10 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.11 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.12 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.13 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.14 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.15 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.16 | Pendiente | Ficha G y alcance histórico E3.1 |
| 27.17 | Pendiente | Ficha G y alcance histórico E3.1 |

## Seguimiento E3.7.1

E3.7 permanece parcialmente aprobada. E3.7.1 verificó el esquema, 13.500 beneficiarios sintéticos, las exportaciones, la conciliación y la recuperación de Laravel y del frontend. La corrección de rendición se incorporó al proyecto principal. La suite del código incorporado aprobó 156 pruebas y 2.197 aserciones con estadísticas actualizadas en el fixture desechable. La corrida con estadísticas frías se conserva en el diagnóstico. El informe registra la duración alcanzada en la resistencia, el objetivo de p95 y las limitaciones pendientes. [Diagnóstico E3.7.1](optimizacion-cierre-e3-7-1.md)
