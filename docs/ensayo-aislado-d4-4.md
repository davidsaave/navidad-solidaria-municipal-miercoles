# D4.4 — Preparación del ensayo aislado de migraciones

**Actualización D4.7.3.** Los recuentos de este informe corresponden al ensayo de su etapa. El inventario local vigente es de 41 tablas y 28 migraciones, con 25 pendientes desde la base sintética de tres entradas. La validación integral documenta dos bloqueos para producción. [Resultados D4.7.3](validacion-integral-d4-7-3.md)

**Fecha** · 23 de noviembre de 2026  
**Estado** · Ensayo local ejecutado tras autorización expresa. Las secciones 1–10 conservan el procedimiento preparado y la sección 11 registra los resultados observados.

La referencia es [D4.3](plan-supabase-d4-3.md) y el [extracto D4.2-D](resultado-supabase-d4-2.md). El punto de partida reproduce el esquema conocido de nueve tablas y las tres entradas iniciales de Laravel. El objetivo final es comprobar 38 tablas y las 26 entradas esperadas, con evidencia de que se preservaron los datos sintéticos iniciales. La preparación evita conexiones a Supabase y a las dos bases de pruebas existentes.

## 1. Entorno de prueba propuesto

| Uso | Host y puerto | Base | Usuario |
| --- | --- | --- | --- |
| Actualización | `127.0.0.1:56444` | `navidad_d44_rehearsal` | `navidad_d44_local` |
| Restauración | `127.0.0.1:56445` | `navidad_d44_restore` | `navidad_d44_restore_local` |

Cada instancia será un clúster PostgreSQL 17 nuevo, inicializado con `initdb` en un directorio distinto y exclusivo del ensayo. Usar PostgreSQL 17.12 si está disponible, UTF-8, un punto de montaje privado sintético por instancia y un directorio separado para artefactos. Fijar y registrar la colación local. Los puertos propuestos quedan sujetos a comprobación de disponibilidad. Si alguno está ocupado, detenerse hasta aprobar otro puerto y ajustar todas las comprobaciones. [Inicialización de PostgreSQL 17](https://www.postgresql.org/docs/17/app-initdb.html)

## 2. Identidad y aislamiento

1. Antes de iniciar cualquier servicio, comprobar que ambos directorios de datos son nuevos, que los puertos están libres y que los binarios son PostgreSQL 17. Generar credenciales diferentes por clúster y guardarlas por un mecanismo temporal restringido. Configurar `scram-sha-256` y escucha exclusiva en `127.0.0.1`. Ejecutar el ensayo en una sesión sin salida de red y sin acceso al proyecto remoto. Permitir únicamente la red loopback necesaria. Verificar el proceso que posee cada puerto y el directorio mediante el mecanismo de control del clúster.
2. Registrar el `system_identifier` de cada clúster desde su directorio de datos con `pg_controldata`. Comprobarlo desde la sesión SQL antes de cada fase. No reutilizar el mismo identificador ni directorio en el origen y la restauración. Para crear cada base nueva, hacer un precontrol equivalente sobre la base de mantenimiento del clúster nuevo y comprobar que el nombre candidato aún no existe.
3. Ejecutar Laravel desde una copia de trabajo independiente, preparada a partir de los archivos aprobados y las dependencias locales de la versión fijada. Excluir todos los `.env*`, cachés de configuración, enlaces o junctions hacia el proyecto y cualquier almacenamiento real. No copiar `backend/.env`, instalar dependencias ni arrancar Laravel desde la raíz original. Usar rutas verificadas del directorio aislado para archivos temporales, almacenamiento y caché. Rechazar scripts ejecutados desde otro directorio.
4. Usar una sesión de procesos aislada. Descartar variables heredadas de Laravel, PostgreSQL y servicios externos, y establecer explícitamente `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_URL` vacío. Pasar `DB_PASSWORD` por un mecanismo temporal sin imprimirla. Usar `SESSION_DRIVER=array`, `CACHE_STORE=array`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync` y claves de aplicación/HMAC nuevas para el ensayo. Para las pruebas de persistencia que requieran otros drivers, habilitar únicamente el recurso local revisado. Rechazar configuraciones cacheadas y conexiones con destinos separados de lectura/escritura.
5. Antes de cada operación, comparar la configuración efectiva del cliente y de Laravel (si interviene) con el destino esperado, y verificar en la sesión SQL el host, puerto, base, `session_user`, `current_user`, versión mayor y `system_identifier`. Confirmar que el resultado corresponde al clúster recién inicializado. El host loopback por sí solo no autoriza una escritura. No emplear `navidad_solidaria_test` ni `navidad_solidaria_disposable_test` para ningún paso.

Precontrol para `psql` en el origen del ensayo. Pasar `cluster_id` desde el identificador local previamente registrado. Usar `-X -w -v ON_ERROR_STOP=1` y fijar explícitamente host, puerto, usuario y base. Las credenciales se suministran fuera del argumento del comando. Para restauración, sustituir **todos** los valores de identidad por los del segundo clúster y confirmar su estado vacío. Una discrepancia cancela la sesión.

```sql
SELECT host(inet_server_addr()) = '127.0.0.1'
   AND inet_server_port() = 56444
   AND current_database() = 'navidad_d44_rehearsal'
   AND session_user = 'navidad_d44_local'
   AND current_user = 'navidad_d44_local'
   AND current_setting('server_version_num')::integer / 10000 = 17
   AND (SELECT system_identifier::text FROM pg_catalog.pg_control_system()) = :'cluster_id'
   AS d44_target_ok \gset
\if :d44_target_ok
\else
  \echo Destino D4.4 incorrecto. Cancelar.
  SELECT 1 / 0;
\endif
```

## 3. Estado inicial reproducible

Usar el DDL de abajo solo tras aprobación y solo detrás del precontrol en la misma sesión `psql`. Materializa los tipos, nulabilidad, cuatro secuencias, defaults, PK, UNIQUE y cinco índices adicionales observados en D4.2-D. El historial se carga como fixture junto con los objetos correspondientes. En el proyecto remoto no se manipula el historial. `sessions.user_id` tiene índice; no se observó FK. La colación heredada depende del clúster.

```sql
BEGIN;
SET LOCAL search_path = public, pg_catalog;
SET LOCAL lock_timeout = '2s';
SET LOCAL statement_timeout = '15s';

-- Cancelar si public ya contiene relaciones de usuario.
SELECT NOT EXISTS (
    SELECT 1 FROM pg_catalog.pg_class AS c
    JOIN pg_catalog.pg_namespace AS n ON n.oid = c.relnamespace
    WHERE n.nspname = 'public' AND c.relkind IN ('r','p','v','m','f','S')
) AS d44_empty \gset
\if :d44_empty
\else
  SELECT 1 / 0;
\endif

CREATE TABLE public.users (
  id bigserial PRIMARY KEY,
  name varchar(255) NOT NULL,
  email varchar(255) NOT NULL CONSTRAINT users_email_unique UNIQUE,
  email_verified_at timestamp(0),
  password varchar(255) NOT NULL,
  remember_token varchar(100),
  created_at timestamp(0),
  updated_at timestamp(0)
);
CREATE TABLE public.password_reset_tokens (
  email varchar(255) PRIMARY KEY, token varchar(255) NOT NULL, created_at timestamp(0)
);
CREATE TABLE public.sessions (
  id varchar(255) PRIMARY KEY, user_id bigint, ip_address varchar(45),
  user_agent text, payload text NOT NULL, last_activity integer NOT NULL
);
CREATE INDEX sessions_user_id_index ON public.sessions (user_id);
CREATE INDEX sessions_last_activity_index ON public.sessions (last_activity);

CREATE TABLE public.cache (key varchar(255) PRIMARY KEY, value text NOT NULL, expiration bigint NOT NULL);
CREATE INDEX cache_expiration_index ON public.cache (expiration);
CREATE TABLE public.cache_locks (key varchar(255) PRIMARY KEY, owner varchar(255) NOT NULL, expiration bigint NOT NULL);
CREATE INDEX cache_locks_expiration_index ON public.cache_locks (expiration);

CREATE TABLE public.jobs (
  id bigserial PRIMARY KEY, queue varchar(255) NOT NULL, payload text NOT NULL,
  attempts smallint NOT NULL, reserved_at integer, available_at integer NOT NULL, created_at integer NOT NULL
);
CREATE INDEX jobs_queue_index ON public.jobs (queue);
CREATE TABLE public.job_batches (
  id varchar(255) PRIMARY KEY, name varchar(255) NOT NULL, total_jobs integer NOT NULL,
  pending_jobs integer NOT NULL, failed_jobs integer NOT NULL, failed_job_ids text NOT NULL,
  options text, cancelled_at integer, created_at integer NOT NULL, finished_at integer
);
CREATE TABLE public.failed_jobs (
  id bigserial PRIMARY KEY, uuid varchar(255) NOT NULL CONSTRAINT failed_jobs_uuid_unique UNIQUE,
  connection text NOT NULL, queue text NOT NULL, payload text NOT NULL, exception text NOT NULL,
  failed_at timestamp(0) NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE public.migrations (id serial PRIMARY KEY, migration varchar(255) NOT NULL, batch integer NOT NULL);
INSERT INTO public.migrations (migration, batch) VALUES
  ('0001_01_01_000000_create_users_table', 1),
  ('0001_01_01_000001_create_cache_table', 1),
  ('0001_01_01_000002_create_jobs_table', 1);

INSERT INTO public.users (name, email, password, email_verified_at, created_at, updated_at) VALUES
  ('D44 usuario histórico A', 'd44-historico-a@example.test', '!d44-fixture-no-login', NULL, '2026-01-01', '2026-01-01'),
  ('D44 usuario histórico B', 'd44-historico-b@example.test', '!d44-fixture-no-login', '2026-01-02', '2026-01-01', '2026-01-02');

COMMIT;
```

La comparación de la base inicial exige nueve tablas, 50 columnas, cuatro secuencias con propiedad vinculada a `id`, 11 restricciones (nueve PK, dos UNIQUE), 16 índices (cinco adicionales) y el lote 1 con IDs 1–3. Confirmar también la ausencia de `users.is_active` y los dos usuarios sintéticos. Las claves se generan por las secuencias, incluyendo las tres entradas del historial.

**Límites de fidelidad.** D4.2-D dejó sin verificar 26 colaciones, el estado efectivo de Data API/Realtime, las identidades separadas de runtime y migración, y la garantía de transporte del tramo interno del pooler. La receta reproduce la estructura de aplicación observada y RLS deshabilitada en esas nueve tablas. El PostgreSQL aislado no reproduce los esquemas administrados, las ACL amplias del creador remoto ni la infraestructura de Supabase. Detener pruebas cuyas conclusiones dependan de colación, permisos administrados, exposición API/Realtime o TLS remoto hasta confirmar esos detalles. Las pruebas estructurales, de integridad y de restauración con fixtures pueden ejecutarse en el entorno aislado una vez autorizado.

## 4. Datos sintéticos por etapa

Usar un prefijo `D44-`, correos `@example.test` y archivos generados para el ensayo. Registrar IDs que devuelva la aplicación y relacionar fixtures por sus claves, evitando depender de números de secuencia fuera del historial base.

| Momento autorizado | Fixture y resultado esperado |
| --- | --- |
| Antes del grupo A | Dos usuarios históricos sin `is_active`, con estados distintos de verificación de correo y un valor de contraseña deliberadamente inutilizable. Guardar una huella de sus columnas originales. Tras agregar la columna, ambos deben aparecer con `is_active=true` y conservar la huella anterior. Los usuarios de pruebas de sesión serán nuevos y tendrán credenciales de prueba gestionadas aparte. |
| Tras el grupo B, en una rama funcional separada | Campaña de año fijo, sectores, puntos, dos menores con fechas sintéticas, un apoderado, inscripciones y proveedor. Usar RUT ficticios generados para el ensayo solo donde la validación lo exija. Incluir caso de inscripción duplicada y vínculo de apoderado histórico. |
| Tras el grupo C, en la rama funcional | Juguetes y saldo inicial, compra por tres unidades, recepción parcial, reserva, asignación, autorización, entrega y reversión. Probar recepción excesiva y concurrencia de dos procesos sobre el mismo saldo, con verificación de que no se duplique la operación. |
| Tras el grupo D, en la rama funcional | Compras neta y bruta exacta, dos entregas con comprobante, una con firma PNG sintética y otra sin firma, y fotografía sintética de entrega y de catálogo. Comprobar integridad y acceso permitido/denegado por recurso. |
| En todas las etapas | Conservar las tres entradas iniciales exactas. Registrar los nombres añadidos por Laravel, sus lotes y orden. Sin filas ajenas o duplicadas. |

La rama principal del ensayo aplica el DDL desde el estado inicial sin insertar operaciones entre los grupos. Una rama funcional usa una restauración o base aislada propia y carga fixtures cuando las tablas y reglas aplicables ya existen. Esta separación evita que datos añadidos para pruebas cambien el comportamiento del ensayo de actualización. Cualquier preparación de roles para fixtures queda sujeta a aprobación específica. El ensayo no invoca seeders como efecto colateral de una migración.

## 5. Orden de las 23 migraciones

Los números corresponden a la secuencia exacta de [D4.3](plan-supabase-d4-3.md). Guardar antes del ensayo un manifiesto de nombres y SHA-256 de los **26** archivos. Las rutas de ejecución se limitan al grupo aprobado.

| Grupo | Archivos pendientes, en orden | Historial/tablas esperados al terminar |
| --- | --- | --- |
| A · Acceso y auditoría | D4.3 1–3, desde `2026_11_19_000001` hasta `2026_11_19_044007`. | 6 entradas, 15 tablas. |
| B · Campañas, personas, catálogo y compras | D4.3 4–13, `2026_11_19_050001–050010`. | 16 entradas, 31 tablas. |
| C · Entrega e integridad | D4.3 14–19, `2026_11_19_050011–050016`. | 22 entradas, 38 tablas. |
| D · Extensiones finales | D4.3 20–23, `2026_11_20_000001` y `2026_11_22_000001–000003`. | 26 entradas, 38 tablas. |

**Transformaciones y reversión.** `is_active` aplica el valor inicial `true` a usuarios existentes. El grupo D aplica defaults a los campos nuevos de catálogo e inventario y clasifica las líneas existentes como `net`. Confirmar esos efectos con fixtures en una rama de prueba aparte si se requiere validar datos previos a ese grupo. Revertir puede eliminar tablas, columnas, rutas o valores nuevos. Restaurar la antigua regla de IVA puede rechazar precios brutos y reponer `NOT NULL` falla con comprobantes sin firma. Una reversión del ensayo debe usar su copia de recuperación. Cualquier prueba explícita de `down()` requiere una copia desechable adicional y aprobación.

## 6. Comandos protegidos de migración

Los comandos se preparan para ejecución posterior. El lanzador será externo al repositorio, se invocará desde la copia aislada y abortará antes de llamar a Laravel si hay archivos `.env*`, caché de configuración o un directorio inesperado. La sesión debe disponer del manifiesto aprobado y las credenciales locales temporales.

1. Convertir el grupo de la tabla en rutas absolutas a los archivos del manifiesto aprobado. Verificar nombre, SHA-256, orden lexicográfico y coincidencia con el tramo pendiente exacto. Rechazar rutas relativas, enlaces a otra copia, grupos vacíos y cualquier selección que incluya las tres migraciones base. Antes de cada etapa, verificar que `public.migrations` contenga exactamente el prefijo anterior del manifiesto.
2. Verificar `DB_URL` vacío, `pgsql` como conexión efectiva, parámetros idénticos al precontrol SQL y ausencia de opciones `read/write` o de un segundo destino. Antes de la llamada, ejecutar la verificación de host, puerto, base, ambos usuarios, versión e identificador desde la conexión efectiva de Laravel. Si cambia la sesión o se pierde la conexión, detener la etapa. Verificar también el historial tras la llamada.
3. La llamada debe hacerse desde el mismo proceso PHP que ya verificó Laravel, mediante su kernel. Así se evita invocar un segundo proceso Artisan que pueda cargar otra configuración. Ejemplo de la llamada una vez validados `$kernel` y `$paths`:

```php
$status = $kernel->call('migrate', [
    '--database' => 'pgsql',
    '--path' => $paths,
    '--realpath' => true,
    '--no-interaction' => true,
]);
echo $kernel->output();
if ($status !== 0) {
    exit($status);
}
```

El nombre de conexión es fijo. La protección depende del precontrol de Laravel, del clúster y de la red aislados y del manifiesto exacto. No ejecutar `migrate` sin `--path` ni construir los argumentos a partir de un destino de usuario libre. No usar `migrate:fresh`, `migrate:reset`, `--seed` ni un rollback automático. Los arneses actuales de Chrome y concurrencia contienen destinos de pruebas anteriores. Validar y autorizar su adaptación aislada antes de usarlos en D4.4. [Migraciones Laravel 13](https://laravel.com/docs/13.x/migrations)

## 7. Procedimiento de respaldo

1. Con la identidad de la instancia de origen confirmada y los escritores detenidos, registrar UTC, clúster, base, commit o huella del artefacto, estado del historial y punto de corte. Hacer un respaldo antes del grupo A. Para comprobar recuperación de evidencias, repetir tras los fixtures del grupo D en la rama funcional.
2. Usar `pg_dump` de PostgreSQL 17 con host, puerto, base y usuario explícitos, `--format=custom` y archivo fuera de los directorios de datos. Auditar salida, código de retorno, lista de contenido mediante `pg_restore --list` y SHA-256. Conservar un inventario separado de roles y ACL locales que deban reconstruirse. El artefacto solo contendrá datos de ensayo. [pg_dump](https://www.postgresql.org/docs/17/app-pgdump.html) · [pg_restore](https://www.postgresql.org/docs/17/app-pgrestore.html)
3. En el mismo punto de corte, capturar únicamente el volumen sintético de `storage/app/private`. Guardar rutas relativas, tamaños y hashes. Verificar que todas las rutas resueltas permanezcan dentro del volumen temporal. Vincular el manifiesto del volumen y el del respaldo SQL mediante un identificador de corte. Las claves sintéticas necesarias para probar descifrado se conservan aparte. [Alcance de los respaldos de Supabase](https://supabase.com/docs/guides/platform/backups)

## 8. Procedimiento de restauración conjunta

1. Confirmar la identidad de `127.0.0.1:56445/navidad_d44_restore`, el usuario dedicado, el identificador del segundo clúster y una base vacía. Rechazar un destino con datos.
2. Validar los dos manifiestos y el mismo punto de corte. Restaurar el archivo con `pg_restore --exit-on-error --single-transaction`, con host, puerto, usuario y base fijados. Evitar `--clean` y `--create`. Si se usa `--no-owner --no-acl` para restaurar bajo el propietario local, reconstruir solo las ACL sintéticas aprobadas y registrar la diferencia en el ensayo. No sobrescribir una base existente para repetir un fallo.
3. Restaurar el volumen privado en su ruta aislada y comprobar las sumas antes de probar Laravel. Configurar las claves del mismo corte por el mecanismo temporal. Verificar referencias a firmas y fotografías, detección de archivos ausentes, acceso por rol e imposibilidad de servir esos archivos públicamente.
4. Medir tiempo transcurrido y cantidad de operaciones recuperadas respecto al punto de corte. Aceptar cuando catálogo, historial, secuencias, huellas de las filas sintéticas, saldos, importes y archivos coincidan, y el resultado quede dentro de los RPO/RTO aprobados. Registrar los tiempos incluso cuando el ensayo no cumpla los objetivos.

## 9. Validaciones y criterios de parada

| Momento | Validación |
| --- | --- |
| Base inicial | Identidad del clúster y de Laravel. Catálogo y tres entradas exactas. Huellas sintéticas, secuencias y ausencia de objetos de grupos posteriores. |
| Antes de cada grupo | Nueva verificación de identidad. Manifiesto, prefijo del historial, respaldo recuperable y ausencia de objetos inesperados. Configurar límites de bloqueo y ejecución aprobados para PostgreSQL en el proceso local. |
| Después de A | 6 migraciones y 15 tablas. Los dos usuarios conservan sus columnas iniciales y ambos tienen `is_active=true`. Verificar tablas de roles/auditoría y que no se sembraron permisos o usuarios. |
| Después de B | 16 migraciones y 31 tablas. Verificar FK, claves compuestas, integridad de recepción y unicidad de inscripciones, saldos y catálogos. |
| Después de C | 22 migraciones y 38 tablas. Verificar CHECK, FK compuestas, índices parciales y trazabilidad de movimientos. |
| Después de D | 26 migraciones y 38 tablas. Verificar `price_basis`, regla de IVA y CHECK de firma opcional. Cotejar el catálogo completo con D4.1. |
| Rama funcional y restaurada | Operaciones y denegaciones esperadas, concurrencia, integridad de saldos, archivos y hashes, y cumplimiento de los objetivos de recuperación. |

Detener ante identidad dudosa, desvío en catálogo o historial, huellas que cambien sin explicación, error o bloqueo, backup incompleto, evidencia referenciada ausente o dependencia de una configuración remota sin verificar. Registrar la última migración confirmada. Una ejecución fallida puede haber confirmado archivos previos. Repetir desde una base nueva o una restauración aprobada del punto de control correspondiente.

## 10. Riesgos y decisiones pendientes

- Aprobar instancias, puertos, roles locales, directorios, RPO/RTO y la ejecución de los SQL de preparación y los grupos. Revisar el manifiesto antes de materializar la base inicial.
- Aprobar la política de activación de usuarios existentes antes de llevar el resultado al proyecto remoto. El ensayo usa únicamente usuarios ficticios y demuestra el default actual.
- La prueba local de migraciones y recuperación no certifica ACL, RLS administrada, Data API, Realtime, colaciones remotas o el tramo pooler → PostgreSQL. Esas garantías se validarán en una etapa separada.
- Cualquier uso de `RefreshDatabase` requiere autorización y una base desechable distinta del ensayo de actualización y del destino de restauración. Los seeders tampoco forman parte de los comandos preparados.
- Tras autorización, documentar identidad efectiva, huellas, estado antes/después de cada grupo y observaciones del restablecimiento. Mantener las bases existentes y Supabase fuera del circuito del ensayo.

**Cierre** · Se cotejaron los archivos locales y el extracto D4.2-D y se prepararon DDL, fixtures, controles y procedimiento. No se crearon instancias, bases, tablas o fixtures, ni se ejecutaron comandos de migración, respaldo o restauración. El ensayo queda pendiente de autorización.

## 11. Ejecución autorizada de D4.4

**Resultado** · Las 23 migraciones se aplicaron y el respaldo conjunto se recuperó en el segundo clúster. No se modificaron los archivos de migración ni se ejecutaron seeders. El ensayo no autoriza cambios en Supabase.

### Identidad, aislamiento y estado inicial

| Función | Dirección, base y rol | PostgreSQL y clúster | Directorio de datos |
| --- | --- | --- | --- |
| Actualización | `127.0.0.1:56444` · `navidad_d44_rehearsal` · `navidad_d44_local` | 17.12 · `7711424177901678156` | `%TEMP%/navidad-d44-609c4260-fdd9-4790-86d4-bc6517626d39/source/data` |
| Restauración | `127.0.0.1:56445` · `navidad_d44_restore` · `navidad_d44_restore_local` | 17.12 · `7711424215613006568` | `%TEMP%/navidad-d44-609c4260-fdd9-4790-86d4-bc6517626d39/restore/data` |

Los clústeres fueron inicializados exclusivamente para el ensayo, con UTF-8, colación local `C`, credenciales nuevas, SCRAM y escucha en loopback. Los guardas comprobaron los dos usuarios de sesión, base, host, puerto, versión, directorio de datos e identificador de clúster. Laravel arrancó desde una copia temporal sin archivos `.env` de proyecto y con un nombre de archivo de entorno inexistente. Usó caché y sesiones en memoria, correo en memoria y almacenamiento privado temporal por instancia. Se verificó al cierre que `backend/.env` conservó su huella.

El origen partió de **9 tablas, 50 columnas, 4 secuencias, 11 restricciones y 16 índices**. Cargó exactamente los tres nombres base con IDs 1–3 y lote 1 y dos usuarios sintéticos sin `is_active`. Se verificó el archivo de respaldo base con `pg_restore --list`. Un defecto del primer comparador local omitía el usuario efectivo en el valor esperado. El lanzador abortó antes de migrar. Tras cotejar los valores individuales, se corrigió únicamente el comparador temporal. La comprobación completa pasó en la siguiente ejecución.

### Resultado por migración

Los tiempos son los informados por Laravel para cada archivo. No hubo errores de migración.

| Migración | Duración (ms) | Resultado |
| --- | ---: | --- |
| `2026_11_19_000001_add_is_active_to_users_table` | 171.33 | Completada |
| `2026_11_19_000002_create_activity_logs_table` | 46.12 | Completada |
| `2026_11_19_044007_create_permission_tables` | 69.01 | Completada |
| `2026_11_19_050001_create_campaigns_table` | 23.90 | Completada |
| `2026_11_19_050002_create_sectors_and_delivery_points_tables` | 19.61 | Completada |
| `2026_11_19_050003_create_guardians_and_children_tables` | 35.84 | Completada |
| `2026_11_19_050004_create_child_guardians_table` | 28.84 | Completada |
| `2026_11_19_050005_create_campaign_registrations_tables` | 42.66 | Completada |
| `2026_11_19_050006_create_toy_categories_and_toys_tables` | 27.31 | Completada |
| `2026_11_19_050007_create_inventory_balances_table` | 14.46 | Completada |
| `2026_11_19_050008_create_suppliers_and_purchases_tables` | 25.57 | Completada |
| `2026_11_19_050009_create_purchase_items_table` | 16.37 | Completada |
| `2026_11_19_050010_create_purchase_receipts_tables` | 33.92 | Completada |
| `2026_11_19_050011_create_toy_assignments_table` | 48.98 | Completada |
| `2026_11_19_050012_create_delivery_authorizations_table` | 30.28 | Completada |
| `2026_11_19_050013_create_deliveries_tables` | 57.65 | Completada |
| `2026_11_19_050014_create_inventory_movements_table` | 40.98 | Completada |
| `2026_11_19_050015_create_delivery_receipts_and_evidence_tables` | 33.65 | Completada |
| `2026_11_19_050016_add_business_integrity_constraints` | 11.24 | Completada |
| `2026_11_20_000001_add_c1_campaign_and_child_details` | 28.24 | Completada |
| `2026_11_22_000001_add_inventory_catalog_fields` | 5.07 | Completada |
| `2026_11_22_000002_support_exact_gross_purchase_prices` | 3.61 | Completada |
| `2026_11_22_000003_allow_unsigned_delivery_receipts` | 1.24 | Completada |

| Grupo | Historial | Tablas | Tiempo total de la llamada |
| --- | ---: | ---: | ---: |
| A | 6 | 15 | 3024,4 ms |
| B | 16 | 31 | 477,6 ms |
| C | 22 | 38 | 422,0 ms |
| D | 26 | 38 | 235,5 ms |

Las 26 entradas quedaron en el orden del manifiesto y los tres registros iniciales se conservaron. Se cotejaron los SHA-256 de los archivos de la copia contra el manifiesto del repositorio antes de cada grupo. Tras D, los nombres, tipos, nulabilidad, definiciones de restricciones e índices adicionales del origen coincidieron con la referencia local D4.1. Se observaron 329 columnas, 192 restricciones, 73 índices adicionales a los de respaldo de restricciones y 63 claves foráneas. Tras la restauración todas las restricciones aparecieron validadas y no había índices inválidos ni pendientes.

### Datos, respaldo y restauración

- Los dos usuarios históricos conservaron la huella de sus columnas iniciales en todos los grupos y en la restauración. Ambos recibieron `is_active=true`. Los grupos no tenían datos de negocio entre ellos. Los defaults y constraints nuevos se comprobaron en catálogo y los casos de negocio se cargaron al final.
- Se cargaron fixtures Laravel con un operador y permisos sintéticos mínimos, una campaña, dos menores ficticios, dos inscripciones, compras neta y bruta, una recepción parcial, dos asignaciones y dos entregas. Un primer intento de fixture rechazó la recepción por falta de un permiso sintético. La transacción no dejó filas. Se ajustó únicamente el fixture temporal y la segunda ejecución pasó. La entrega con firma, la entrega sin firma y las fotos de entrega y de catálogo produjeron tres archivos privados sintéticos en total.
- El respaldo final usó `pg_dump` en formato custom y un ZIP del volumen del mismo corte. El catálogo del dump incluyó las 38 entradas de datos. El respaldo conjunto duró **1181 ms**. El dump base quedó disponible como punto de control previo a migraciones.
- La base y el volumen de restauración estaban vacíos. Tras comprobar las sumas de ambos archivos, se restauró el dump con `--single-transaction --exit-on-error --no-owner --no-acl` bajo el propietario local de restauración y se extrajo el volumen en su ruta privada. La restauración conjunta duró **1271 ms** y la verificación completa terminó a los **2044 ms** desde su inicio. Son mediciones de un conjunto sintético pequeño.
- Coincidieron el historial completo y las huellas y conteos de las **38 tablas**, el estado de las **29 secuencias** y las rutas y hashes de los **3 archivos privados**. No se encontraron referencias rotas ni archivos huérfanos en el volumen sintético.

| Artefacto local del ensayo | SHA-256 |
| --- | --- |
| `base.dump` | `5A34C72F2AAACF8B2B11461A29BBA46B8EB9BB149AFE424C3CFAC76AC2DD4911` |
| `final.dump` | `A9146D0A88F1F3F8B74D37C83B6989F8347A4E0B4B4ECE2A2455866F435C04AF` |
| `private.zip` | `972CCC64935C06359B2FD8C8DE72A0FFE8AB0E4BC34DC070A8221CF1F8A2BF2A` |

Los artefactos y manifiestos se conservaron en el directorio temporal D4.4. Los dos servidores se detuvieron tras reconfirmar sus identidades. Sus directorios de datos se conservaron.

### Pruebas posteriores y diferencias pendientes

La verificación en Laravel se ejecutó sobre la base restaurada en una transacción de solo lectura. Comprobó el saldo de cuatro unidades y cero reservas, seis movimientos, recepción parcial, total bruto de 16, total neto con IVA de 119, comprobantes con y sin firma, relaciones entre entregas y registros, descifrado de un valor sintético y listado privado de la evidencia por el servicio de Laravel. El listado de archivos coincidió con el conjunto de rutas referenciadas. No se ejecutaron `RefreshDatabase`, Chrome ni las suites de concurrencia sobre la restauración.

El catálogo restaurado mantuvo nombres, tipos, columnas e índices. El volcado y la restauración cambiaron la forma textual de **18 CHECK y un predicado de índice**. Se comprobaron las diferencias con una normalización acotada de casts sobre arrays y de la agrupación de términos `AND`, conservando los operandos y valores. Las 19 expresiones coincidieron tras esa comprobación.

**Diferencias respecto a Supabase.** La colación del ensayo fue `C` y las 26 colaciones redactadas por D4.2-D siguen sin verificar. Los propietarios y ACL del ensayo son locales. `--no-owner --no-acl` prueba recuperación de datos y estructura con el propietario local y deja fuera la reproducción de los permisos remotos. El ensayo no reproduce los esquemas administrados, RLS/ACL de producción, Data API, Realtime ni el tramo interno del pooler. Tampoco acredita tiempo de recuperación ni capacidad con volumen de producción.

**Siguiente etapa recomendada.** Revisar por separado la evidencia de Data API/Realtime, los privilegios por defecto del rol migrador, la identidad del runtime, el tramo TLS interno y la política de activación de usuarios existentes. Acordar RPO/RTO y repetir la restauración con volumen representativo y permisos de preproducción aprobados antes de decidir una ventana remota. No se conectó a Supabase ni a las dos bases de prueba existentes durante la ejecución de D4.4.
