# D3 — Preparación para producción

**Fecha de revisión** · 23 de noviembre de 2026

**Dictamen** · El código y las pruebas locales permiten preparar un ensayo de preproducción. La salida a producción queda condicionada a reconciliar el esquema real de Supabase, validar la seguridad con la configuración de alojamiento y demostrar la recuperación conjunta de PostgreSQL y los archivos privados.

**Alcance** · Revisión de código, configuración de ejemplo, archivos de bloqueo, migraciones, [arquitectura](arquitectura.md), [instalación](instalacion.md) y [auditoría D1](auditoria-d1.md). D2.1 registró 26 migraciones y 34 pruebas PHPUnit con 323 aserciones sobre PostgreSQL local. D2.2 registró C1–C5 en Chrome, lint, build, Pint y 25 pruebas PHP con 395 aserciones. Son resultados previos del entorno local. En D3 se consultó documentación pública y se leyeron archivos del repositorio. Quedaron fuera de la ejecución las pruebas, las conexiones a bases de datos, las migraciones, los cambios de configuración y el despliegue.

## 1. Arquitectura propuesta

| Componente | Alojamiento y comunicación |
| --- | --- |
| React 19, TypeScript, Bootstrap y Vite | Publicar `frontend/dist` como archivos estáticos. Usar un origen HTTPS municipal con fallback a `index.html` para rutas de React, como `/reset-password`. Servir el HTML con revalidación y los assets con hash con caché larga. |
| API Laravel 13 y PHP 8.4 | Servidor Linux administrado con proxy HTTPS y PHP-FPM, con raíz web en `backend/public`. En el origen propuesto, enrutar `/api/*`, `/sanctum/csrf-cookie` y `/up` a Laravel antes del fallback de la SPA. Restringir el acceso directo al backend y las rutas internas de monitoreo según la topología. |
| PostgreSQL 17 en Supabase | Laravel usa Eloquent/PDO sobre una conexión autenticada y cifrada. Confirmar la versión mayor y las capacidades del proyecto de destino. React consume únicamente la API JSON de Laravel. |
| Sesiones y permisos | Sanctum usa cookies, CSRF y el guard `web`. Spatie aplica permisos en Laravel y los servicios controlan el acceso por recurso. Usar sesiones y caché compartidas entre réplicas, inicialmente en PostgreSQL con las tablas existentes y capacidad medida. |
| Comprobantes y evidencias | PostgreSQL conserva comprobantes, claves de archivo y metadatos. Firmas, fotos de entrega y fotos del catálogo se guardan en `storage/app/private` a través de `Storage::disk('local')`. Montar un volumen persistente, cifrado y respaldable fuera de la raíz web. Con varias réplicas, compartir ese volumen o diseñar y probar un cambio de almacenamiento. Cambiar `FILESYSTEM_DISK` por sí solo deja los flujos que seleccionan explícitamente el disco `local` en ese disco. |
| Servicios operativos | Correo transaccional para invitaciones/restablecimientos, gestor de secretos, almacenamiento de respaldos y colector de métricas/logs. El proveedor y los responsables quedan por definir. |

El mismo origen reduce la configuración de cookies. Si se aprueban subdominios separados, deben compartir dominio registrable. Validar CORS con credenciales, lectura del token XSRF y alcance de la cookie antes de elegir esa variante. [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum) · [Despliegue estático con Vite](https://vite.dev/guide/static-deploy)

## 2. Requisitos del servidor

- **Backend** · PHP 8.4 con parches, Composer 2 durante el build y extensiones requeridas por Laravel y los paquetes bloqueados, incluidas DOM, cURL, Fileinfo, Mbstring, OpenSSL, PDO, Session y XML. Añadir `pdo_pgsql`, `xmlwriter` y `zlib` por la conexión y la generación de XLSX. Verificar requisitos de plataforma y extensiones tanto en CLI como en PHP-FPM. Habilitar OPcache y restringir escritura a los directorios de runtime necesarios, incluidos `storage` y `bootstrap/cache`. [Requisitos y despliegue de Laravel 13](https://laravel.com/docs/13.x/deployment)
- **Frontend** · El lockfile fija React 19.3.1, TypeScript 7.0.2 y Vite 8.3.8. Compilar con una versión LTS de Node compatible con el lockfile, por ejemplo Node 24 LTS, y fijar la versión en CI. El alojamiento de la SPA solo necesita servir estáticos. [Requisitos de Vite](https://vite.dev/guide/) · [Versiones de Node.js](https://nodejs.org/en/about/previous-releases)
- **Capacidad** · Estimar operadores concurrentes, volumen anual de registros, tamaño y retención de fotos, y simultaneidad de exportaciones. Dimensionar workers, conexiones, memoria, disco privado y espacio temporal con una prueba representativa. Coordinar `upload_max_filesize`, `post_max_size`, límite del proxy y timeouts. La aplicación permite hasta 5 MiB por firma o foto de entrega y 4 MiB por foto de catálogo. Incluir margen para el cuerpo multipart.
- **Red** · DNS institucional, certificados renovables y alertas de expiración. Permitir salida por rutas autorizadas a PostgreSQL, correo y observabilidad. Definir los proxies de confianza y verificar la IP que Laravel usa en los límites por cliente.

## 3. Configuración y seguridad

| Área | Configuración propuesta y verificación |
| --- | --- |
| Aplicación | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` y `FRONTEND_URL` con las URL HTTPS canónicas. Probar redirección HTTP a HTTPS, errores JSON sin stack trace y ausencia de contenido mixto. Activar HSTS tras confirmar la cobertura HTTPS del dominio. |
| SPA | Fijar `VITE_API_BASE_URL` al origen HTTPS en el build. El cliente usa localhost como fallback. Las variables `VITE_*` son públicas y quedan incluidas en el bundle. Verificar el artefacto antes de publicarlo. |
| Cookies y CSRF | `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` y `SESSION_PATH=/`. En el mismo origen, omitir un dominio de cookie compartido. Configurar `SANCTUM_STATEFUL_DOMAINS` y `CORS_ALLOWED_ORIGINS` con hosts/orígenes concretos y sin entradas locales. La cookie de sesión es HttpOnly y el cliente debe poder leer el token XSRF. Probar sesión, mutación con CSRF y rechazo sin CSRF desde un navegador real. |
| Sesiones y caché | Validar `SESSION_DRIVER=database`, `CACHE_STORE=database`, expiración aprobada y `SESSION_ENCRYPT=true` en preproducción. Compartir configuración y clave entre réplicas. Verificar regeneración al iniciar sesión, invalidación al salir, cuenta inactiva y expiración. |
| Secretos | Inyectar `APP_KEY`, `PERSONAL_DATA_HMAC_KEY`, `DELIVERY_AUTHORIZATION_HMAC_KEY`, credenciales de base y correo mediante el gestor. Las claves HMAC deben ser distintas, persistentes, aleatorias y de al menos 32 bytes. Respaldar las versiones y probar su recuperación. Una rotación de cifrado requiere una estrategia para descifrar datos anteriores. Rotar HMAC de datos personales requiere reindexación y la clave de autorizaciones exige un plan para códigos activos. |
| PostgreSQL | Configurar `DB_CONNECTION=pgsql`, host, puerto, base, usuario y secreto del entorno. Usar una sola fuente efectiva para el destino y revisar precedencia de `DB_URL`. Preferir `DB_SSLMODE=verify-full` y CA instalada para el host elegido. Verificar TLS con el usuario real de PHP-FPM. El valor `require` de la plantilla exige cifrado, pero queda pendiente validar la identidad del servidor. |
| Correo y registros | Configurar `MAIL_MAILER` de entrega real desde el gestor. El mailer `log` de la plantilla registraría contenido de mensajes de restablecimiento. El enlace actual lleva correo y token en la query de `/reset-password`. Omitir esa query en logs del proxy/CDN, restringir referrers y excluir cuerpos, cookies, credenciales, RUT y códigos de la telemetría. |
| Autorización y límites | Validar los cuatro roles, el último administrador y el acceso a evidencias ajenas por recurso. El código limita login y restablecimiento, exportación a 10 solicitudes/minuto, y búsqueda y registro de entregas a 30/minuto en los endpoints correspondientes. Probar respuestas 429 e IP real detrás del proxy. Mantener `DELIVERY_AUTHORIZATION_MAX_ATTEMPTS=5` según el diseño vigente: el `CHECK` permite de 0 a 5 intentos. Conservar el TTL aprobado de 10 minutos salvo decisión expresa. |
| Archivos y auditoría | Autorizar toda descarga mediante Laravel, comprobar `private, no-store` y excluir API/evidencias del caché compartido. El código de auditoría aplica una lista permitida de metadatos y la consulta requiere `audit.view`. Restringir el acceso al volumen y a las copias, y definir retención, responsables y acceso de recuperación antes de recibir datos reales. |

Referencias para la configuración. [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum) · [Variables de Vite](https://vite.dev/guide/env-and-mode) · [TLS de PostgreSQL en Supabase](https://supabase.com/docs/guides/platform/ssl-enforcement) · [Validación de certificados en PostgreSQL 17](https://www.postgresql.org/docs/17/libpq-ssl.html)

## 4. Riesgos pendientes y operación

| Prioridad | Riesgo o condición | Criterio para resolverlo |
| --- | --- | --- |
| Bloqueante | Esquema, versión, historial y permisos remotos sin verificar. | Informe de diferencias aprobado, ensayo desde una copia compatible y evidencia de que ningún cliente de la Data API accede a tablas de la aplicación. |
| Bloqueante | Pérdida o exposición de archivos y datos de menores. | Volumen privado persistente, política municipal de conservación aprobada, claves recuperables y restauración conjunta ensayada. |
| Alta | Sesiones, CSRF, correo y cabeceras dependen de DNS, proxy y TLS reales. | Pruebas de preproducción sobre la topología aprobada con sesiones, roles, recuperación, 403, 419 y 429. |
| Alta | Reversión de esquema incompatible con determinados datos escritos por la nueva versión. | Ensayo de reversión del código, verificación de lectura/escritura y plan de conciliación de operaciones posteriores al cambio. |
| Alta | Exportaciones síncronas y picos de conexiones pueden afectar la operación de entregas. | Prueba de carga con límites acordados para latencia, errores, memoria, disco temporal y conexiones. |

- **Consultas** · Los índices actuales cubren claves foráneas y combinaciones operativas descritas en §5. Medir las uniones de dashboard, los filtros de campaña, fecha y punto, los listados con paginación profunda y las búsquedas con comodín inicial. Un B-tree convencional puede aportar poco a estas búsquedas. Revisar planes con datos sintéticos representativos y evaluar índices adicionales o `pg_trgm` solo con evidencia y aprobación. Medir bloqueos y espera de conexiones en recepciones y entregas. [PostgreSQL 17: EXPLAIN](https://www.postgresql.org/docs/17/using-explain.html)
- **Exportaciones** · La API obtiene hasta 10.001 filas y rechaza superar 10.000. Materializa filas, genera el cuerpo CSV/XLSX antes de responder y el XLSX usa XMLWriter y compresión en PHP. Medir memoria por worker, CPU, tiempo y concurrencia cerca del límite; verificar auditoría, campos excluidos y rechazo al excederlo. Si la capacidad queda corta, evaluar streaming o una cola privada como cambio separado.
- **Procesos programados** · `routes/console.php` no registra tareas de negocio y la revisión de `app` y `routes` no encontró trabajos encolados propios. La plantilla define `QUEUE_CONNECTION=database`. No se requiere un worker permanente para el flujo observado. Aprobar y monitorear tareas operativas de backups, renovación TLS y mantenimiento de retención. Si aparecen jobs o agenda de Laravel, supervisar el worker y habilitar un único scheduler coordinado.
- **Monitoreo y errores** · `/up` sirve como señal de arranque. Añadir un chequeo privado de disponibilidad de PostgreSQL y del volumen, y alertas de 5xx, latencia, 419/429 anómalos, conexiones, bloqueos, espacio, exportaciones fallidas, correo y antigüedad de respaldos. Centralizar logs sanitizados con ID de solicitud, acceso restringido y retención acordada. Mantener la auditoría de negocio separada del log técnico. [Health route y modo de depuración en Laravel](https://laravel.com/docs/13.x/deployment)
- **Actualizaciones** · Construir versiones inmutables desde lockfiles, revisar dependencias en CI y probar el conjunto frontend/API en preproducción. Aplicar cambios de esquema por pasos compatibles con la versión previa cuando sea posible. Planificar parches de PHP, sistema y PostgreSQL y ensayar cambios de versión mayor. Mantener la versión anterior lista para revertir y recargar PHP-FPM y cualquier proceso persistente después del cambio.

## 5. Plan de migración a Supabase

### Inventario y orden local

El orden de Laravel sigue los nombres de los archivos de [migración](../backend/database/migrations). El repositorio define 26 migraciones y 37 tablas creadas por esos archivos, más `migrations`, que Laravel crea como historial.

| Orden | Objetos esperados y controles principales |
| --- | --- |
| `0001_01_01_000000–000002` | `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`. Correo único, índices de sesiones/caché y cola. |
| `2026_11_19_000001–000002`, `044007` | `users.is_active`, `activity_logs`, `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`. Índices de actor, evento/fecha y objeto. Roles/permisos únicos por nombre y guard. |
| `2026_11_19_050001–050005` | `campaigns`, `sectors`, `delivery_points`, `guardians`, `children`, `child_guardians`, `campaign_code_counters`, `campaign_registrations`. HMAC únicos donde corresponde, índices parciales para vínculos vigentes y apoderado principal, y unicidad por campaña/niño y campaña/secuencia. Índices por campaña, punto y estado. |
| `2026_11_19_050006–050010` | `toy_categories`, `toys`, `inventory_balances`, `suppliers`, `purchases`, `purchase_items`, `purchase_receipts`, `purchase_receipt_items`. SKU y saldo por juguete/punto únicos. Claves foráneas compuestas aseguran que artículo y recepción correspondan a la misma compra. |
| `2026_11_19_050011–050016` | `toy_assignments`, `delivery_authorizations`, `deliveries`, `delivery_items`, `inventory_movements`, `delivery_receipts`, `delivery_evidence`. Unicidad parcial de asignación vigente y entrega efectiva, HMAC de código único cuando existe, claves compuestas, orígenes de movimientos y reversión. `050016` agrega controles de integridad PostgreSQL de fechas, cantidades, saldos, montos y estados relacionados. |
| `2026_11_20_000001`, luego `2026_11_22_000001–000003` | Detalles de campaña y niño, campos de catálogo y mínimo de inventario, modalidad de precio neto/bruto y comprobantes con firma opcional. Verificar el `CHECK` de IVA actualizado y que los tres metadatos de firma estén juntos o todos nulos. |

El esquema remoto conocido hoy se limita al destino arquitectónico Supabase/PostgreSQL. La documentación local indica que el esquema, las políticas y los grants remotos no se han inspeccionado. Sin un inventario autorizado o un volcado de esquema sanitizado, el estado de cada objeto anterior queda **indeterminado**. La documentación pública describe el comportamiento de la plataforma, pero la versión, el historial y los privilegios de un proyecto requieren evidencia del propio proyecto.

### Comparación futura y tratamiento de conflictos

1. Solicitar un inventario de solo lectura o un volcado sin filas ni secretos, con versión, esquemas, tablas, columnas, tipos, defaults, secuencias, índices y predicados, restricciones validadas, funciones, triggers, extensiones, propietarios, ACL, privilegios futuros, políticas RLS y configuración de Data API. Contrastar el historial `migrations` por archivo y lote. Revisar dependencias de otros consumidores si el proyecto es compartido.
2. Clasificar cada migración local como **pendiente**, **equivalente verificada**, **aplicada con diferencias** o **en conflicto**. Priorizar colisiones en `public.users`, `sessions`, `cache`, tablas de permisos y `migrations`. `auth.users` pertenece a otro esquema y no sustituye a `public.users` de Laravel. Comparar también columnas existentes, nombres/predicados de índices, propietarios, secuencias y filas incompatibles con nuevos `CHECK`, `UNIQUE` y claves foráneas. La configuración actual fija `search_path=public`. Un esquema privado distinto requiere revisar configuración, migraciones y consultas antes de adoptarlo.
3. En destino limpio autorizado, ensayar los lotes en orden sobre preproducción y verificar los objetos finales. En destino con solapamientos o datos, detener la aplicación de migraciones hasta aprobar una reconciliación específica y ensayarla con la estructura y volumen representativos. Evitar `migrate:fresh`, recreaciones, borrados y marcar migraciones por coincidencia de nombres.
4. Usar conexión directa con red compatible para migración y restauración. Para Laravel persistente, evaluar conexión directa o pooler de sesión si solo hay IPv4. Evitar seleccionar el pooler compartido de transacción por defecto: su tratamiento de sentencias preparadas y estado de sesión requiere pruebas con PDO. Registrar identidad efectiva, TLS, ventana y bloqueos antes de ejecutar un lote autorizado. [Conexiones a PostgreSQL en Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres)
5. Aprobar el estado de los roles de aplicación antes de usar `RolePermissionSeeder`. Este sincroniza permisos y puede reemplazar asignaciones configuradas. Usarlo una vez en un esquema nuevo aprobado o aplicar una reconciliación autorizada en uno existente. Crear el primer administrador con `app:admin:create-first` de forma interactiva y autorizada tras validar ese paso.

### Privilegios y exposición

- **Roles SQL** · Separar rol propietario/migrador temporal del rol de Laravel. El rol de ejecución debe tener `CONNECT`, `USAGE` de esquema, acceso a las secuencias necesarias y DML limitado a operaciones reales por tabla. Dar `INSERT` a la auditoría y `SELECT` cuando se requiera su lectura o el retorno de IDs, sin conceder modificación rutinaria. Reservar DDL y escritura al historial para el migrador. Evitar superusuario, rol dueño, `BYPASSRLS`, `CREATEDB` y `CREATEROLE` para la aplicación. Ensayar transacciones, permisos de secuencia y los flujos con la identidad de ejecución. [Privilegios de PostgreSQL 17](https://www.postgresql.org/docs/17/ddl-priv.html)
- **Data API y RLS** · Para un proyecto exclusivo, proponer desactivar Data API. Si el proyecto es compartido, confirmar dependencias y excluir los objetos de la aplicación de la superficie expuesta. Revisar y revocar grants innecesarios de tablas, secuencias, vistas y funciones a `anon`, `authenticated`, `service_role` y `PUBLIC` según cada objeto. Revisar privilegios por defecto de los roles que crean objetos, por separado de los grants existentes. Si hay tablas expuestas, habilitar RLS con políticas explícitas y probar el rechazo desde identidades API. Para Laravel, RLS requiere políticas compatibles con su rol SQL y sus operaciones. Sanctum y Spatie no suministran identidad de Supabase Auth a PostgreSQL. Probar también vistas, funciones y exposición por Realtime si está habilitado. [Seguridad de Data API](https://supabase.com/docs/guides/api/securing-your-api) · [RLS](https://supabase.com/docs/guides/database/postgres/row-level-security)

## 6. Respaldos y recuperación

1. Acordar **RPO** (pérdida máxima aceptable) y **RTO** (tiempo máximo de recuperación), retención, responsables y presupuesto. Confirmar la cobertura real del plan de Supabase y elegir respaldos administrados o PITR según el RPO. Añadir una copia lógica cifrada y separada para las recuperaciones acordadas. Verificar qué roles y secretos deben recrearse tras restaurar. [Respaldos y PITR de Supabase](https://supabase.com/docs/guides/platform/backups)
2. Respaldar por separado el volumen privado y el material de recuperación de secretos, con accesos limitados. Vincular cada copia de archivos con un punto de recuperación de PostgreSQL y la versión desplegada. Usar un manifiesto de rutas y sumas, con snapshots coordinados bajo pausa de escrituras o una estrategia probada de versiones. Incluir comprobantes, firmas, fotos de entrega y catálogo. Los backups de base no contienen los archivos del volumen ni los binarios de Supabase Storage si este se adoptara después. [Alcance del respaldo de Supabase](https://supabase.com/docs/guides/platform/backups)
3. Ensayar restauración a un destino aislado con salidas de correo deshabilitadas. Recuperar base, archivos y claves correspondientes. Validar migraciones, restricciones, permisos, secuencias, saldos y movimientos, descifrado y búsqueda por HMAC, existencia y sumas de evidencias. Probar acceso privado por recurso, autenticación y exportación. Medir RPO/RTO observados y documentar responsables, tiempos y pasos faltantes.
4. Ante un incidente, detener escrituras, preservar una copia del estado afectado y registrar el punto UTC de recuperación. Restaurar primero en aislamiento, comparar las operaciones posteriores y aprobar su conciliación antes del cambio de destino. Invalidar sesiones restauradas y tokens de restablecimiento conforme al procedimiento acordado. Confirmar que ninguna evidencia referenciada falte antes de reabrir.

## 7. Lista previa al despliegue

- [ ] Aprobados destino, versión PostgreSQL, región, presupuesto, responsables y retención municipal.
- [ ] Inventario remoto conciliado y lote/ventana autorizados. Destino efectivo, TLS e identidad SQL comprobados.
- [ ] Restore probado de base, volumen y claves. RPO/RTO observados dentro del objetivo.
- [ ] Artefactos reproducibles de frontend y backend. Dependencias, lint, Pint, build y pruebas C1–C5 verificados en el candidato.
- [ ] HTTPS, proxy, cookies, CSRF, CORS, correo, redacción de logs y accesos por rol verificados en preproducción.
- [ ] Grants, Data API y RLS verificados con identidades de prueba. Evidencia y contenido sensible fuera de la caché compartida.
- [ ] Capacidad de base, archivos y exportaciones validada con volumen representativo. Límites, alertas, versiones anteriores y contactos de reversión listos.

## 8. Procedimiento de despliegue propuesto

1. Tras la autorización, construir y conservar artefactos versionados desde los lockfiles, sin dependencias de desarrollo en el runtime PHP. Verificar la plataforma y el destino público de la SPA. Preparar preproducción con datos ficticios.
2. Configurar proxy, secretos, correo, montaje privado y usuarios SQL. Ensayar migración, checks de acceso y reversión. En el corte, pausar escrituras y procesos que puedan modificar datos; tomar respaldo coordinado y registrar punto de recuperación.
3. Confirmar identidad y estado del destino. Aplicar únicamente el lote aprobado, con un solo ejecutor y registro de resultado. Confirmar historial, ACL y controles antes de habilitar escrituras. Aplicar seeding y bootstrap administrativo únicamente cuando estén autorizados.
4. Activar backend y SPA como un par compatible, generar cachés de Laravel con la configuración final y recargar los procesos. Validar `/up`, base, volumen, login, recuperación, CSRF, roles, inscripción, compra, entrega, evidencia y exportación mediante el plan aprobado. Coordinar los chequeos de escritura para evitar introducir fixtures en datos reales.
5. Habilitar tráfico de forma controlada, observar errores y métricas durante la ventana y registrar versiones, aprobaciones, pruebas y responsables. Ante fallos de integridad, seguridad o recuperación, mantener la pausa y activar §9.

## 9. Plan de reversión

- **Fallo de aplicación con esquema compatible** · Pausar escrituras, volver al par frontend/API anterior, conservar base, archivos y claves, y recargar procesos. Validar sesiones, permisos y lectura/escritura en los flujos afectados antes de reabrir.
- **Fallo durante la migración** · Detener el lote, registrar lo ya aplicado y verificar el estado real y los objetos antes de decidir entre corrección hacia adelante y reversión autorizada. Laravel puede haber confirmado migraciones anteriores del mismo lote.
- **Incompatibilidad de datos** · Evitar rollback ciego. `2026_11_22_000002` restaura un cálculo de IVA que puede rechazar compras registradas con precio bruto. `2026_11_22_000003` vuelve a exigir firma y puede fallar cuando existan comprobantes sin firma. Si la versión anterior resulta incompatible, conservar los datos y priorizar un arreglo hacia adelante o restaurar base y archivos sincronizados en un destino aislado. Conciliar escrituras posteriores al punto elegido antes de cambiar tráfico. Cualquier restauración sobre un destino con datos requiere aprobación explícita.

## 10. Decisiones que requieren autorización

1. Elegir proveedor, topología HTTPS, proyecto Supabase dedicado o compartido, región, presupuesto y ventana de cambio.
2. Autorizar el inventario remoto de solo lectura o entregar un volcado de esquema sanitizado. Aprobar después la reconciliación, el lote, el rol migrador y cualquier cambio de Data API, RLS o grants.
3. Aprobar almacenamiento privado, política de conservación, RPO/RTO, plan de backup/PITR, acceso al gestor de secretos y ensayo de restauración.
4. Autorizar recursos de preproducción, pruebas de capacidad, cambios de código o configuración que surjan del ensayo, y operaciones iniciales de permisos y administrador.
5. Autorizar el despliegue, el cambio de DNS o tráfico, las migraciones efectivas y cualquier operación de reversión que afecte datos. D3 concluye con este plan.

## Actualización E3.6 para la preparación del runtime

El límite de 10.000 filas sigue aplicando al CSV. Las rutas nuevas de XLSX detallado y consolidado generan progresivamente en disco y requieren ext-zip, XMLWriter y PostgreSQL. Dimensionar memoria, timeouts y temporales con la carga representativa. Mantener GD y las restricciones de evidencia E3.5. Validar sesiones y descargas autenticadas HTTPS en el entorno autorizado. [Requisitos y métricas E3.6](reportes-excel-rendicion-e3-6.md)
