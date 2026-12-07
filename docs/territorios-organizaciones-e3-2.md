# E3.2 · Territorios, organizaciones y acceso

## Base comprobada

Se cotejó el documento original «Requerimientos ENTREGA REGALOS - Municipalidad San Joaquín.docx» antes de cambiar el código. El cotejo conserva los 532 IDs de E3.1 y establece un conjunto independiente de 53 requisitos funcionales municipales. El acta pide ingresar el RUT infantil y no define cómo resolver su ausencia. Se mantiene la decisión autorizada de disponer del campo, validarlo al ingresarlo y permitir que quede vacío. La lectura QR continúa como alcance de la fase de entregas. [Matriz y cotejo](matriz-cumplimiento-municipal-e3.md#cotejo-e32-con-el-documento-original)

E2.1 es la última entrega identificada. No encontré un paquete, referencia de Git ni informe que acreditara E2.2. Los 197 archivos operativos comparables que no cambiaron en E3.2 coinciden con las huellas del inventario E2.1. El árbol de trabajo de `Documents` conserva esa base funcional.

## Cambios entregados

- `Sector` representa el territorio en React y Laravel. Se conservan tabla, código e identificadores existentes. El detalle expone organizaciones, puntos y conteos. La lista muestra conteos de organizaciones, puntos y beneficiarios. El límite de siete es una referencia municipal. Los territorios relacionados conservan protección contra eliminación.
- El Administrador crea, edita y activa o desactiva Juntas de Vecinos, jardines infantiles y otras organizaciones. Cada organización tiene territorio, tipo, estado e identificador propio. La identificación de duplicados aplica por territorio, tipo y nombre con espacios normalizados y comparación `lower(name)` de PostgreSQL según su colación. El historial de auditoría identifica actor, evento, campos modificados, territorio y estado. Si hay inscripciones o adscripciones, se conserva el territorio histórico.
- El Administrador autoriza o retira organizaciones desde el formulario del Encargado. PostgreSQL conserva fechas, actores y vigencias de adscripción. Las solicitudes repetidas son idempotentes. Se mantienen los roles actuales y la asignación de Entregador por punto.
- Laravel restringe las opciones, nuevas inscripciones, búsquedas y solicitudes de rechazo del Encargado. Las nuevas inscripciones requieren una organización activa autorizada en el territorio seleccionado. El ámbito se comprueba en el servidor. La detección existente evalúa candidatos de manera central y responde de forma genérica ante coincidencias externas sin entregar nombres ni identificadores. E3.3 completará el flujo municipal de revisión y la identidad canónica.
- El selector de inscripción diferencia carga, error de conexión, territorio sin puntos visibles, puntos inactivos y puntos sin horario válido. Los puntos históricos visibles se marcan **Fecha y horario por definir**. Las opciones inactivas o sin programación quedan deshabilitadas y Laravel mantiene la validación de inscripción. Se conservó la consulta original de puntos programados para otros clientes. Las pantallas de inventario, preparación de entregas, usuarios y reportes siguen con sus catálogos y permisos propios.

## Causa reproducida y corrección del selector

Con un Administrador sintético, la consulta de puntos por territorio devolvió el punto activo. Con el mismo territorio y un filtro de campaña, devolvió cero resultados porque faltaba la fila de `delivery_schedules`. La reproducción anterior al cambio pasó con una prueba y cuatro aserciones. En el registro municipal, el cliente solicita `include_unscheduled=1` y calcula disponibilidad para la campaña seleccionada. El portal trae puntos visibles del ámbito del Encargado y presenta el mismo estado. Chrome verificó puntos programados, históricos e inactivos, y el cambio rápido a un territorio vacío sin arrastrar resultados anteriores.

## API y permisos

| Operación | Endpoint | Autorización y alcance |
| --- | --- | --- |
| Administrar territorios y consultar conteos | `GET /api/sectors`, `GET /api/sectors/{id}`, `POST /api/sectors`, `PATCH /api/sectors/{id}` | `sectors.view` o `sectors.manage` según acción |
| Gestionar organizaciones | `GET /api/organizations`, `POST /api/organizations`, `PATCH /api/organizations/{id}` | Administrador y `sectors.manage` |
| Consultar y cambiar adscripciones | `GET /api/users/{user}/organizations`, `PUT` o `DELETE /api/users/{user}/organizations/{organization}` | Administrador y `users.update`. El alta exige que la cuenta sea de Encargado. |
| Consultar puntos de un territorio | `GET /api/delivery-points?sector_id=…&campaign_id=…&include_unscheduled=1` | `delivery_points.view`. Se conserva la consulta estricta sin ese parámetro. |
| Cargar opciones del Portal | `GET /api/portal/registration-options` | `portal.access`, `campaign_registrations.create` y adscripciones activas |
| Inscribir y consultar | `POST /api/portal/registrations`, `POST /api/portal/registration-search` | Permisos de portal y organización autorizada, o acceso de autor para registros históricos sin organización |
| Consultar y tramitar solicitudes | `GET /api/portal/rejections`, `POST /api/portal/rejections/lookup`, `POST /api/portal/rejections` | Permisos existentes de solicitud y acceso a la inscripción dentro del ámbito |
| Entregar regalos | `/api/deliveries` y confirmación de entrega | Permisos existentes y punto asignado al Entregador |

## Arquitectura

```mermaid
flowchart LR
    A[Administrador] --> F[React]
    E[Encargado] --> F
    D[Entregador] --> F
    F -->|HTTPS y API REST| L[Laravel y Sanctum]
    L --> P[Autorización por rol y recurso]
    P --> M[Territorios y organizaciones]
    P --> R[Inscripción y solicitudes]
    P --> T[Entrega y evidencia]
    M --> G[(PostgreSQL)]
    R --> G
    T --> G
    T --> S[Archivos privados]
```

```mermaid
erDiagram
    SECTORS ||--o{ ORGANIZATIONS : contiene
    SECTORS ||--o{ DELIVERY_POINTS : contiene
    ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERSHIPS : autoriza
    USERS ||--o{ ORGANIZATION_MEMBERSHIPS : recibe
    ORGANIZATIONS o|--o{ CAMPAIGN_REGISTRATIONS : origina
    CAMPAIGNS ||--o{ CAMPAIGN_REGISTRATIONS : agrupa
    CHILDREN ||--o{ CAMPAIGN_REGISTRATIONS : participa
    DELIVERY_POINTS ||--o{ CAMPAIGN_REGISTRATIONS : atiende
    DELIVERY_POINTS ||--o{ DELIVERY_SCHEDULES : programa
    CAMPAIGNS ||--o{ DELIVERY_SCHEDULES : delimita
    DELIVERY_POINTS o|--o{ USERS : asigna
```

## Migración y transición

`2026_12_01_000001_create_participating_organizations.php` incorpora `organizations`, `organization_memberships` y la FK opcional `campaign_registrations.organization_id`. Se agregan índices para territorio, organización y campaña, unicidad de identidad de organización y unicidad parcial de adscripción vigente. Las FK restringen la eliminación de referencias y la adscripción exige fechas y actores coherentes.

El ensayo creó registros previos a la migración, reaplicó E3.2 y comprobó las huellas de seis filas en usuarios, territorios, puntos, campañas, beneficiarios e inscripciones. Coincidieron los valores originales y los IDs. El vínculo nuevo quedó nulo. Organizaciones y adscripciones quedaron vacías. En un segundo montaje desechable desde cero se verificaron **45 tablas y 34 migraciones**. La prueba utiliza el clúster comprobado en `127.0.0.1:56549`. La demo persistente sigue en E2.1.

Antes de actualizar la demo, preparar el catálogo oficial y una lista autorizada de adscripciones para cada Encargado operativo. Habilitar estas adscripciones en un proceso explícito y auditado. Las inscripciones históricas sin relación confirmada conservan su valor nulo y acceso de autor conforme al flujo existente. La transición debe documentar las validaciones de catálogo, el respaldo recuperable, las ventanas de trabajo y la comprobación posterior. Los horarios se registran solo cuando la municipalidad los define.

## Pruebas ejecutadas

| Prueba | Resultado |
| --- | --- |
| PostgreSQL 17.12 desechable | Verificación de host, puerto, base, rol y directorio. Migración desde el esquema de E2.1, preservación de seis filas sintéticas y montaje limpio. |
| PHPUnit completo | **144 pruebas, 1.791 aserciones**, incluidos los casos de concurrencia existentes. La referencia era 141 pruebas y 1.734 aserciones. Se agregaron tres escenarios E3.2 y dos escenarios existentes recibieron adscripciones sintéticas para conservar su recorrido operativo. |
| Pruebas municipales | Alta y edición, conteos, identidad de organización, registro de cambios, integridad histórica, cero y varios puntos, fecha pendiente, punto inactivo, autorización de organización, punto ajeno, revocación y respuesta privada a duplicado externo. |
| Pint, Oxlint y TypeScript | Aprobados. Se corrigieron las advertencias de React detectadas durante la primera corrida de Oxlint. |
| Build de React | Vite aprobó con 2.216 módulos y salida fuera del árbol del proyecto. |
| Chrome DevTools | Autenticación de Administrador, Encargado y Entregador en 1440×900, 768×1024 y 390×844. Se comprobó el selector administrativo, el cambio de territorio, la inscripción del Encargado desde el formulario y el acceso operativo del Entregador. Se verificaron también respuestas prohibidas fuera de ámbito. |

La primera corrida de PHPUnit mostró que PHP cargaba sin Sodium y el directorio de vistas temporal estaba incompleto. Las ejecuciones finales habilitaron Sodium solo en el proceso y prepararon el almacenamiento temporal. Chrome requirió modo headless fuera del sandbox. Las sesiones y los recorridos con escritura usaron PostgreSQL desechable.

Para reproducir la suite, iniciar un clúster temporal propio en el host y puerto del ensayo y preparar un proceso con la configuración aislada de `backend/phpunit.pgsql.xml`. Se requieren los identificadores desechables reconocidos por las pruebas de concurrencia, directorios de vistas, sesiones y evidencias temporales y una clave sintética independiente. Comprobar la conexión efectiva de Laravel y el directorio de PostgreSQL antes de migrar. Ejecutar `php artisan migrate --force --no-interaction` únicamente tras esa comprobación. La suite completa se ejecutó con `php -d extension=sodium vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result tests`, usando las variables aisladas. La validación de navegador usó la SPA compilada apuntando a la API desechable de loopback y sesiones en esa misma base, con un perfil Chrome temporal por rol.

## Propuesta E3.3

- Mantener un estado de revisión independiente del operativo. Proponer `pendiente_validacion`, `validado` y `observado` para revisión municipal. Registrar coincidencias como `posible`, `descartada` o `confirmada` en un historial separado con actor, fecha y motivo. Las decisiones confirmadas referencian una identidad canónica. No fusionar personas automáticamente.
- Exigir revisión favorable y ausencia de coincidencias pendientes para nuevas reservas y confirmaciones de entrega. Cuando una observación aparezca después de reservar, conservar el saldo reservado hasta una decisión autorizada y auditada. Verificar el estado en la misma transacción que la reserva o entrega para cerrar carreras.
- Mantener la unicidad efectiva por campaña e identidad canónica. La capa de base de datos debe proteger el invariante junto con los bloqueos de asignación e inventario. Validar por separado las carreras de ingreso, revisión, reserva y confirmación.
- Implementar 0–10 años y bandas 0–3, 4–7 y 8–10 con una fecha de referencia coherente. Mantener el RUT infantil opcional y validado al informarlo. Mantener RUT del adulto obligatorio. Incorporar sexo en todos los recorridos requeridos y conservar los datos históricos desconocidos sin inventarlos.
- Confirmar cómo tratar una inscripción histórica con revisión desconocida, qué acción municipal levanta un bloqueo, cómo se concilian reservas si se confirma un duplicado y qué fecha se usará cuando una campaña histórica carece de inicio. Tramitar las solicitudes de rechazo por su flujo existente con decisión y auditoría.

## Archivos

- `backend/app/Http/Controllers/Api/CampaignRegistrationController.php`
- `backend/app/Http/Controllers/Api/DeliveryPointController.php`
- `backend/app/Http/Controllers/Api/OrganizationController.php`
- `backend/app/Http/Controllers/Api/RegistrationRejectionController.php`
- `backend/app/Http/Controllers/Api/SectorController.php`
- `backend/app/Models/CampaignRegistration.php`
- `backend/app/Models/Organization.php`
- `backend/app/Models/OrganizationMembership.php`
- `backend/app/Models/Sector.php`
- `backend/app/Models/User.php`
- `backend/app/Services/CampaignRegistrationService.php`
- `backend/app/Services/RegistrationRejectionService.php`
- `backend/app/Support/ActivityEventCatalog.php`
- `backend/database/migrations/2026_12_01_000001_create_participating_organizations.php`
- `backend/routes/api.php`
- `backend/tests/Feature/CampaignManagementTest.php`
- `backend/tests/Feature/DeliveryWorkflowIntegrationTest.php`
- `backend/tests/Feature/MunicipalOrganizationTest.php`
- `frontend/src/admin/AdminUsersPage.tsx`
- `frontend/src/admin/OrganizationMemberships.tsx`
- `frontend/src/App.tsx`
- `frontend/src/campaign/CampaignPages.tsx`
- `frontend/src/campaign/OrganizationsPage.tsx`
- `frontend/src/campaign/pointAvailability.tsx`
- `frontend/src/campaign/pointSchedule.ts`
- `frontend/src/campaign/RegistrationPortal.tsx`
- `docs/matriz-cumplimiento-municipal-e3.md`
- `docs/territorios-organizaciones-e3-2.md`

E3.2 termina con verificación desechable. Quedan pendientes E3.3 a E3.8, el catálogo oficial, la actualización autorizada de la demo, el ensayo de volumen y las verificaciones físicas de firma y cámara.
