# Arquitectura y módulo de acceso

## Componentes

- **Frontend:** React 19, TypeScript y Bootstrap 5.3. Axios envía cookies y encabezados CSRF a la API.
- **Backend:** Laravel 13 expone REST JSON y aplica validación, autenticación, autorización y reglas de negocio.
- **Persistencia:** PostgreSQL alojado en Supabase. Eloquent es la capa de persistencia y Laravel es el único componente de la aplicación que accede a la base.
- **Sesión:** Sanctum autentica la SPA propia con el guard `web`, cookies y sesiones. No se usan tokens Bearer ni `localStorage` para autenticar la SPA.
- **Permisos:** Spatie Laravel Permission separa permisos del catálogo de roles; ambos usan `guard_name=web`.

El frontend no debe inicializar `supabase-js` para consultar tablas de la aplicación. Las dependencias Supabase que ya están en el package frontend no se usan en el flujo de este módulo.

## Flujo de autenticación

1. Axios solicita `GET /sanctum/csrf-cookie`.
2. El navegador conserva la cookie de sesión y `XSRF-TOKEN`; Axios envía las cookies y el token CSRF en solicitudes mutables.
3. `POST /api/login` autentica con el guard `web`, verifica que la cuenta esté activa y regenera la sesión.
4. `GET /api/me` devuelve el usuario, roles y permisos efectivos.
5. `POST /api/logout` cierra el guard, invalida la sesión y regenera el token CSRF.

## Endpoints

| Método y ruta | Acceso | Función |
| --- | --- | --- |
| `GET /sanctum/csrf-cookie` | Público | Inicializa cookies y token CSRF. |
| `POST /api/login` | Público, limitado por tasa | Inicia sesión si la cuenta está activa. |
| `POST /api/logout` | Sesión activa | Cierra e invalida la sesión. |
| `GET /api/me` | Sesión activa | Devuelve usuario, roles y permisos efectivos. |
| `POST /api/forgot-password` | Público, limitado por tasa | Solicita un enlace con respuesta no enumerable. |
| `POST /api/reset-password` | Público, limitado por tasa | Restablece contraseña con token válido. |
| `GET /api/users` y `GET /api/users/{user}` | `users.view` | Lista paginada o consulta usuarios. |
| `POST /api/users` | `users.create` | Crea cuenta activa y solicita enlace de establecimiento de contraseña. |
| `PATCH /api/users/{user}` | `users.update` | Actualiza nombre o correo. |
| `PATCH /api/users/{user}/status` | `users.deactivate` | Activa o desactiva una cuenta. |
| `PUT /api/users/{user}/roles` | `users.assign_roles` | Cambia los roles asignados. |
| `GET /api/roles`, `GET /api/permissions` | `permissions.manage` | Consulta roles base y catálogo. |
| `PUT /api/roles/{role}/permissions` | `permissions.manage` | Actualiza permisos de un rol no protegido. |
| `GET /api/audit-logs` | `audit.view` | Consulta actividad administrativa paginada. |

Sanctum SPA requiere que frontend y API compartan el dominio de nivel superior. En producción se recomienda desplegarlos en subdominios del mismo dominio registrable. Para desarrollo, usa el mismo hostname con puertos distintos y decláralos en `SANCTUM_STATEFUL_DOMAINS`.

## Cookies, CORS y CSRF

- La cookie de sesión es HttpOnly; su atributo Secure se activa por defecto con `APP_ENV=production` y debe mantenerse habilitado en producción HTTPS.
- `SameSite=Lax` es el valor base. `SameSite=None` solo corresponde a un despliegue realmente cross-site y exige Secure.
- CORS acepta orígenes definidos en `CORS_ALLOWED_ORIGINS`, con credenciales habilitadas y sin comodín de origen.
- `SANCTUM_STATEFUL_DOMAINS` identifica los hosts/puertos de la SPA; el nombre de host debe coincidir entre las URLs usadas por el navegador.
- Las rutas de API requieren `Accept: application/json`; los errores de validación se devuelven como JSON `422`.

## Roles base y permisos

Los permisos son nombres estables independientes de los roles. El seeder asigna la matriz inicial:

| Rol | Permisos iniciales |
| --- | --- |
| Administrador | Catálogo administrativo y operativo completo. |
| Coordinador | Consulta de comprobantes y descarga de evidencias mediante permisos específicos, además de sus permisos operativos. |
| Encargado | Operaciones autorizadas de niños, inventario y entregas; carga de fotografías según permiso. |
| Entregador | Consulta, descarga y carga de evidencia únicamente de sus propias entregas autorizadas. |

Solo Administrador recibe `users.create`, `users.update`, `users.deactivate`, `users.assign_roles` y `permissions.manage`. La asignación de permisos a roles se limita a los permisos efectivos del actor. El rol Administrador no se puede editar desde la API.

Laravel comprueba permisos en cada endpoint. Los guards de ruta en React solo mejoran la navegación y no conceden acceso por sí mismos.

## Protección del último administrador

La activación, desactivación, asignación de roles y creación de usuarios pasan por `AdminUserManager`. Las operaciones usan una transacción y bloquean la fila del rol Administrador con `SELECT ... FOR UPDATE` antes de modificar su membresía; así serializan los cambios concurrentes y rechazan dejar cero administradores activos. El comando de bootstrap usa el mismo bloqueo.

## Auditoría

`activity_logs` guarda actor, tipo/ID del objeto, acción, metadatos mínimos y fecha. No se guardan contraseñas, tokens de restablecimiento, cookies, IDs de sesión, cuerpos de solicitud ni correo en intentos de login fallidos. La lectura requiere `audit.view`.

Las tablas/migraciones nuevas y su aplicación en PostgreSQL son operaciones distintas. En esta implementación se generaron archivos de migración y se dejó pendiente su ejecución. No se consultó ni modificó el esquema de Supabase.

## Seguridad Supabase pendiente de despliegue

No se consultó la configuración de Data API, grants, RLS ni el rol exacto de conexión. Antes de producción, verificar que clientes `anon`/`authenticated` no puedan leer o modificar tablas de la aplicación directamente, que Laravel use credenciales solo de servidor y que las políticas RLS/grants correspondan a la estrategia de acceso elegida. No publiques secretos en React.

## Modelo local de campaña y operación

Se añadieron migraciones locales, pendientes de despliegue, para `campaigns`, `sectors`, `delivery_points`, `children`, `guardians`, `child_guardians`, `campaign_code_counters`, `campaign_registrations`, `toy_categories`, `toys`, `inventory_balances`, `suppliers`, `purchases`, `purchase_items`, `purchase_receipts`, `purchase_receipt_items`, `toy_assignments`, `delivery_authorizations`, `deliveries`, `delivery_items`, `inventory_movements`, `delivery_receipts` y `delivery_evidence`. Las relaciones y restricciones están definidas en las migraciones de `backend/database/migrations`; el estado real de Supabase no se ha inspeccionado ni alterado en esta etapa.

Los niños pueden carecer de RUT. El RUT, cuando existe, se cifra con `APP_KEY` y se indexa mediante HMAC para búsquedas de igualdad. Los apoderados requieren RUT. Se requiere configurar `PERSONAL_DATA_HMAC_KEY` y `DELIVERY_AUTHORIZATION_HMAC_KEY` como valores aleatorios distintos, persistentes y de al menos 32 bytes en el gestor de secretos del entorno; no se deben versionar sus valores. Si se rotan, las búsquedas HMAC dejan de coincidir hasta ejecutar una migración de reindexación planificada. Teléfono y correo de apoderados se cifran con Laravel Crypt.

`ChildRegistrationService` detecta candidatos con mismo nombre/apellido/fecha para revisión humana cuando falta RUT. `CampaignRegistrationService` emite códigos `NAV-AAAA-NNNNNN`. `InventoryService` serializa reservas con bloqueo de fila, impide reservar stock no disponible y libera reservas canceladas. `PurchaseReceivingService` incrementa existencias solamente al contabilizar una recepción, con límites contra sobre recepción. `DeliveryAuthorizationService` almacena solo HMAC de códigos de seis dígitos, con caducidad y límite de intentos; la autorización presencial guarda quién, cuándo y la referencia documental. `DeliveryService` confirma entregas, guarda una firma PNG/JPEG en almacenamiento privado, genera un comprobante inmutable y conserva la entrega anulada junto con movimientos compensatorios. La anulación exige un segundo usuario autorizado.

La API local incluye consulta de comprobante, descarga autenticada de firma, carga/descarga de fotografías y auditoría de esos accesos. El acceso se autoriza por rol y por recurso: el Coordinador consulta y descarga mediante permisos específicos; el Entregador queda limitado a entregas donde figura como responsable; el Encargado carga evidencia según permiso; el Administrador tiene acceso total. Los archivos se guardan en el disco privado local, sin URL pública permanente. La API C1 añade campañas, sectores, puntos de entrega, directorio protegido de niños, verificación de posibles duplicados e inscripciones. Los endpoints de inventario, compras, autorizaciones y registro/anulación de entregas siguen fuera del alcance C1. El plazo de conservación queda sujeto a definición municipal. Las migraciones no configuran RLS; grants/RLS y Data API requieren revisión antes del despliegue.

La migración 050016 agrega `CHECK` PostgreSQL para cantidades, estados y montos; esas restricciones específicas no se reproducen en SQLite. El conjunto actual de pruebas Feature se ejecutó con `RefreshDatabase` usando la configuración dedicada `backend/phpunit.pgsql.xml` y la base local `navidad_solidaria_test`; esto verifica el esquema en la instancia local, no el esquema remoto de Supabase.

## Correcciones locales de integridad y evidencias

Las líneas de recepción incluyen la compra y usan claves foráneas compuestas para asegurar que la recepción y el artículo pertenezcan a la misma compra. El servicio bloquea la recepción y el artículo, permite recepciones parciales y contabiliza cada línea una sola vez. Las relaciones niño-apoderado terminadas se conservan; una nueva vinculación crea un registro histórico distinto.

Las autorizaciones de terceros guardan el RUT cifrado y su HMAC, validan el RUT del receptor y consumen o revocan el código una sola vez. El HMAC del código es único mientras está vigente y se elimina cuando se consume, bloquea, revoca o expira, lo que permite reutilizar códigos aleatorios sin conservar hashes históricos. La entrega y la reversión mantienen sus relaciones y movimientos asociados.

Los endpoints de comprobantes y evidencias verifican rol, permiso, recurso y, para el Entregador, que sea responsable de la entrega. Se sirven streams privados, sin URL pública permanente; las lecturas, descargas y denegaciones quedan registradas en auditoría. La política final de conservación y una prueba de integración en PostgreSQL siguen pendientes.

La auditoría usa una lista permitida de campos por evento. No registra motivos escritos por usuarios, valores de RUT, códigos, tokens, credenciales ni contenido de firmas; el endpoint devuelve una proyección explícita con metadatos filtrados y no incluye el correo del actor. Los RUT de proveedores se conservan opcionalmente cifrados con Laravel Crypt y con HMAC para búsquedas; el modelo no permite asignar directamente los campos cifrados mediante asignación masiva, y `SupplierRegistrationService` centraliza su protección.

La detección de posibles duplicados de niños compara nombres normalizados sin distinguir mayúsculas, acentos ni espacios repetidos y usa la fecha de nacimiento para formar candidatos. Diferencias de segundo apellido solo descartan coincidencias cuando ambos registros tienen ese dato. Los candidatos quedan pendientes de revisión humana; no se fusionan ni eliminan automáticamente. Se añadieron índices para las claves foráneas que no quedaban cubiertas por índices compuestos existentes.

## API C1: campañas e inscripciones

| Método y ruta | Permiso | Función |
| --- | --- | --- |
| `GET /api/campaigns`, `GET /api/campaigns/{campaign}` | `campaigns.view` | Listado filtrable y detalle. |
| `POST /api/campaigns`, `PATCH /api/campaigns/{campaign}`, `PATCH /api/campaigns/{campaign}/status`, `DELETE /api/campaigns/{campaign}` | `campaigns.manage` | Administración; no permite borrar campañas con operaciones. |
| `GET /api/sectors`, `GET /api/sectors/{sector}` | `sectors.view` | Consulta de sectores. |
| `POST /api/sectors`, `PATCH /api/sectors/{sector}`, `DELETE /api/sectors/{sector}` | `sectors.manage` | Administración protegida por relaciones. |
| `GET /api/delivery-points`, `GET /api/delivery-points/{deliveryPoint}` | `delivery_points.view` | Consulta de puntos y sector. |
| `POST /api/delivery-points`, `PATCH /api/delivery-points/{deliveryPoint}`, `DELETE /api/delivery-points/{deliveryPoint}` | `delivery_points.manage` | Administración de puntos activos/inactivos. |
| `GET /api/children`, `GET /api/children/{child}` | `children.directory.view` | Consulta paginada de datos de niños. |
| `POST /api/children/possible-duplicates` | `children.create` | Devuelve coincidencias mínimas para revisión humana. |
| `GET /api/campaign-registrations`, `GET /api/campaign-registrations/{id}`, `GET /api/campaign-registrations/code/{code}` | `campaign_registrations.view` | Lista, detalle y consulta por código. |
| `POST /api/campaign-registrations` | `campaign_registrations.create` | Crea inscripción, niño/apoderado si corresponde y vínculo histórico dentro de una transacción. |

La inscripción calcula la edad con la fecha de inicio de la campaña, valida edad de 1 a 10 años, RUT chileno y punto activo del sector elegido. Los posibles duplicados requieren confirmación humana explícita. Los códigos `NAV-AAAA-NNNNNN` se generan en backend y la API de consulta no revela RUT. La preparación de QR se limita a disponer del código identificador: escaneo, entregas y comprobantes no forman parte de C1.

La matriz C1 permite a Administrador y Coordinador administrar campañas, sectores y puntos. Encargado puede consultar opciones e inscribir según sus permisos; Entregador no puede consultar directorios privados ni crear inscripciones. Todas estas reglas se aplican en middleware/controladores Laravel, además de reflejarse en la navegación React.

## C3.2 — Precios de compra en CLP

- **Precio neto:** Laravel calcula el IVA unitario como el 19 % del neto, redondeado al peso más cercano. Los medios pesos se redondean hacia arriba. Un neto de $50 da $10 de IVA y $60 de total unitario.
- **Precio con IVA:** Laravel conserva el bruto exacto, redondea el neto obtenido al dividir el bruto por 1,19 y asigna la diferencia al IVA. Un bruto de $3 se reparte en $3 de neto y $0 de IVA. Uno de $16 se reparte en $13 de neto y $3 de IVA.
- **Cantidades y acumulación:** cada línea multiplica los importes unitarios por la cantidad y el documento suma las líneas, sin otro redondeo. Tres unidades de $16 dan $39 netos, $9 de IVA y $48 de total. Los costos recibidos se acumulan con los mismos importes unitarios y las cantidades realmente recibidas.
- **Vista previa:** `POST /api/purchases/quote` requiere `purchases.manage` y devuelve subtotal, IVA y total como cadenas de pesos enteros. React muestra esa respuesta. Laravel aplica el mismo cálculo al guardar y PostgreSQL comprueba el reparto correspondiente a cada modalidad.
- **Historial:** la migración asigna la modalidad neta a líneas anteriores y conserva sus importes. Si una línea antigua se creó con un bruto que el cálculo anterior ajustó, ese bruto de entrada no se puede recuperar a partir de los importes guardados. La edición de una línea nueva restituye su modalidad y su importe de entrada exacto.

## C4 — Asignaciones y entregas

- La asignación reserva una unidad en el punto de la inscripción. Laravel verifica edad, disponibilidad y estado del juguete y del punto. Se conserva la restricción B3 de una asignación vigente por inscripción y juguete.
- El retiro exige el RUT del receptor. Al personal con acceso a inscripciones se le permite consultar la cola. El Entregador consulta únicamente por código exacto y RUT coincidente, y ve el historial de sus propias entregas.
- La autorización presencial registra al verificador y la referencia del respaldo. El código temporal se muestra solo al emitirlo. Su HMAC se borra al usarse, revocarse o bloquearse.
- El comprobante conserva un UUID y una instantánea de la entrega. La firma es opcional y, si existe, sus metadatos se guardan juntos. Las fotografías opcionales se adjuntan mediante el endpoint privado de evidencias. El UUID queda disponible para una futura consulta mediante QR.
- La anulación requiere un operador con permiso de entrega y otro usuario con permiso de auditoría. El segundo usuario emite una aprobación cifrada de cinco minutos vinculada a la entrega, el operador y el motivo. Al aplicarla, se restaura la reserva, se registra el movimiento inverso y el comprobante original queda visible con la entrega marcada como anulada.

## C5 — Dashboard, estadísticas y reportes

| Método y ruta | Función |
| --- | --- |
| `GET /api/dashboard?campaign_id={id}` | Indicadores y series calculados en PostgreSQL para la campaña seleccionada. |
| `GET /api/reports` | Catálogo de reportes, columnas y filtros disponibles para la cuenta. |
| `GET /api/reports/{report}` | Filas paginadas con proyección explícita y filtros validados. |
| `POST /api/reports/{report}/export` | Exportación filtrada en formato `csv` o `xlsx`, con auditoría del actor, campaña cuando aplica, reporte, formato y cantidad de filas. |

Las rutas requieren una sesión activa, `reports.view` y los permisos operativos del recurso. Para consultar entregas de toda una campaña se requiere el permiso de comprobantes global. La matriz base habilita C5 para Administrador y Coordinador. Las pantallas React están en `/dashboard`, `/statistics` y `/reports`.

- El avance divide niños con entrega vigente entre niños con inscripción vigente. Las entregas pendientes son inscripciones en la cola operativa con una reserva vigente. Las entregas anuladas permanecen en el reporte histórico y en la serie por estado.
- El inventario actual es compartido entre campañas. El stock bajo y agotado cuenta saldos por combinación de juguete y punto. Los movimientos se filtran por campaña cuando proceden de una compra, asignación o entrega. Al seleccionar «Movimientos sin campaña» aparecen los ajustes sin vínculo de campaña.
- Los costos agregan los montos unitarios guardados y las cantidades ordenadas y recibidas. Se excluyen compras anuladas del dashboard y del reporte de costos. Las fechas de operaciones con hora se presentan en UTC, y los límites de fecha incluyen ambos días completos.
- Las exportaciones usan los mismos filtros y columnas que el reporte, con un máximo de 10.000 filas por archivo. La proyección excluye nombres de menores y apoderados, RUT, contactos, códigos de retiro, notas, firmas y fotografías. CSV neutraliza texto interpretable como fórmula. XLSX escribe el texto como celdas literales y conserva como texto los importes que exceden la precisión de Excel. La generación XLSX usa XMLWriter y zlib de PHP.

## Arquitectura E1

Las secciones C1–C5 anteriores corresponden a la evolución histórica. El flujo E1 comunica React con Laravel y conserva PostgreSQL como fuente de verdad. Usuarios, comprobantes y fotografías se autorizan por recurso. Los endpoints comerciales retirados quedan excluidos de la operación.

~~~mermaid
flowchart LR
    R[React y Bootstrap] -->|HTTPS y Sanctum| A[Laravel]
    A -->|Permisos y alcance territorial| D[Entregas y solicitudes]
    A -->|Transacciones y bloqueos| I[Inventario]
    D --> P[(PostgreSQL)]
    I --> P
    D --> F[Almacenamiento privado]
~~~

~~~mermaid
erDiagram
    DELIVERY_POINTS o|--o{ USERS : asigna
    DELIVERY_POINTS o|--o{ INVENTORY_BALANCES : almacena
    TOYS ||--o{ INVENTORY_BALANCES : mantiene
    TOY_CATEGORIES o|--o{ TOYS : clasifica_historicamente
    INVENTORY_BALANCES ||--o{ INVENTORY_MOVEMENTS : registra
    DELIVERY_POINTS ||--o{ CAMPAIGN_REGISTRATIONS : recibe
    CAMPAIGN_REGISTRATIONS ||--o{ DELIVERIES : origina
    DELIVERIES ||--o| DELIVERY_RECEIPTS : documenta
    DELIVERIES ||--o{ DELIVERY_EVIDENCE : conserva
~~~

## Programación y actualización E1.3

La programación usa la fecha y el horario mural de America/Santiago. Laravel valida la pertenencia a la campaña y React muestra DD/MM/AAAA y horas de 24 horas. La cola de entregas reconsulta cada 15 segundos mientras la pestaña está visible y también al recuperar el foco. Las consultas se ejecutan con el alcance territorial que aplica Laravel.

~~~mermaid
erDiagram
    CAMPAIGNS ||--o{ DELIVERY_SCHEDULES : programa
    DELIVERY_POINTS ||--o{ DELIVERY_SCHEDULES : ubica
    CAMPAIGNS ||--o{ CAMPAIGN_REGISTRATIONS : inscribe
    DELIVERY_POINTS ||--o{ CAMPAIGN_REGISTRATIONS : atiende
    CAMPAIGN_REGISTRATIONS ||--o{ DELIVERIES : registra
    DELIVERIES ||--o| DELIVERY_RECEIPTS : comprueba
~~~

El par campaña y punto es único en la programación. Las inscripciones históricas conservan su punto y pueden carecer de horario. La hora real vive en la entrega y sus comprobantes se conservan al reprogramar.


## Validación municipal E3.3

Laravel aplica la adscripción del Encargado al registrar o consultar. La revisión de coincidencias se realiza en el ámbito municipal. El servicio de inventario y el de entrega vuelven a comprobar el estado de revisión e identidad antes de modificar su operación. [Informe E3.3](registro-validacion-duplicados-e3-3.md)

~~~mermaid
erDiagram
    CHILDREN o|--o{ CHILDREN : identidad_canonica
    CHILDREN ||--o{ CAMPAIGN_REGISTRATIONS : registra
    CAMPAIGNS ||--o{ CAMPAIGN_REGISTRATIONS : contiene
    CAMPAIGN_REGISTRATIONS ||--o{ MUNICIPAL_REGISTRATION_MATCHES : presenta
    CHILDREN ||--o{ MUNICIPAL_REGISTRATION_MATCHES : candidato
    CAMPAIGN_REGISTRATIONS ||--o{ MUNICIPAL_REGISTRATION_DECISIONS : historial
    MUNICIPAL_REGISTRATION_MATCHES o|--o{ MUNICIPAL_REGISTRATION_DECISIONS : resuelve
    USERS ||--o{ MUNICIPAL_REGISTRATION_DECISIONS : decide
    CAMPAIGN_REGISTRATIONS ||--o{ DELIVERIES : documenta
    DELIVERIES ||--o| CAMPAIGN_EFFECTIVE_AWARDS : activa
    CHILDREN ||--o{ CAMPAIGN_EFFECTIVE_AWARDS : identifica
    CAMPAIGNS ||--o{ CAMPAIGN_EFFECTIVE_AWARDS : delimita
~~~


## Planificación municipal E3.4

La planificación agrega las tablas existentes. La cohorte filtrada se comparte entre la fotografía agregada, el XLSX y el listado paginado de revisión. El inventario municipal compartido tiene un cálculo independiente del filtro de registro. [Informe E3.4](gestion-planificacion-municipal-e3-4.md)

~~~mermaid
flowchart LR
    U[Administrador] --> P[Dashboard y Planificación React]
    P --> G[API de planificación]
    P --> R[API de revisión municipal]
    G --> S[Servicio de planificación]
    R --> S
    S --> C[(Inscripciones y coincidencias)]
    S --> D[(Entregas efectivas y asignaciones)]
    S --> I[(Existencias)]
    G --> X[ReportExport]
    X --> F[Planificación XLSX agregada]
    X --> A[Auditoría de exportación]
~~~

## Consulta QR y entrega E3.5

~~~mermaid
flowchart LR
    P[Portal con ámbito de organización] --> C[Constancia de retiro imprimible]
    C --> Q[QR generado localmente]
    Q --> R[Lector del Entregador]
    M[Búsqueda manual] --> L[Consulta Laravel]
    R --> L
    L --> V[Permisos, campaña, punto y estado]
    V --> F[Verificar adulto y recoger firma]
    F --> T[Confirmación transaccional]
    T --> I[Entrega, inventario y auditoría]
    T --> E[Comprobante y evidencia privada]
~~~

Las dos modalidades llegan a la misma confirmación y a los mismos controles de inventario e identidad. La referencia QR se cifra en Laravel. React genera la imagen y decodifica los cuadros de cámara en memoria. [Informe E3.5](entregas-firma-qr-e3-5.md)
