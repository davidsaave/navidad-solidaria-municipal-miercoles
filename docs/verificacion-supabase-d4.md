# D4.1 — Verificación de compatibilidad con Supabase

**Fecha** · 23 de noviembre de 2026  
**Estado** · Consultas propuestas. El estado remoto sigue sin verificar.

La referencia es PostgreSQL 17 con el esquema `public` que usa Laravel. React se comunica con la API de Laravel. Sanctum y Spatie controlan la sesión y los permisos de aplicación. Las evidencias binarias se alojan en el volumen privado de Laravel. El inventario remoto debe confirmar esta arquitectura antes de aplicar cambios. [Arquitectura](arquitectura.md) · [Preparación D3](preparacion-produccion-d3.md)

Leí las 26 migraciones en orden y contrasté su resultado con una consulta de catálogo sobre `127.0.0.1:55432/navidad_solidaria_disposable_test` en modo de solo lectura. Coincidieron los 26 nombres del historial local. El catálogo local contiene 38 tablas, 329 columnas, 192 restricciones y 73 índices adicionales a los que respaldan restricciones primarias, únicas o de exclusión. Estos números sirven como referencia de revisión. La equivalencia se determina por las definiciones.

Los nueve bloques SQL incluidos se ejecutaron sin errores contra esa misma base desechable, en una transacción de solo lectura. Esta prueba confirma que PostgreSQL 17 acepta las consultas y que Q4 reconoce el historial local. Los roles administrados, grants, TLS remoto y exposición efectiva de Supabase quedan pendientes de verificación.

## 1. Cómo ejecutar la revisión tras obtener autorización

- Confirmar por un canal autorizado proyecto, entorno, endpoint, base y rol observador. Usar la conexión PostgreSQL con TLS y validación del hostname y la CA. Mantener credenciales fuera del documento, argumentos, salida y registro. La IP SQL por sí sola no identifica un proyecto detrás de un pooler.
- Usar un rol observador ya aprobado, sin permisos de escritura operativa, ni privilegios administrativos para la sesión de auditoría. Solicitar una exportación acotada al responsable si el rol no puede ver un dato. No conceder permisos desde esta sesión. El historial es la única tabla de aplicación que se propone leer en esta etapa.
- Abrir una transacción corta de solo lectura por bloque de revisión. Ejecutar el encabezado Q1 primero y confirmar identidad, versión y TLS. Usar la misma sesión mientras esté abierta la transacción. Terminar con `ROLLBACK`, también ante errores. En `psql` usar `-X` y habilitar parada al primer error. Verificar los valores efectivos antes de continuar.
- Las consultas de catálogo devuelven metadatos. Defaults, predicados, expresiones de políticas y entradas de historial inesperadas podrían contener literales que deban sanitizarse. Mantener la salida en un destino restringido y excluir datos personales, secretos y texto de funciones de los informes compartidos. Ante un timeout, revisar el alcance con el responsable antes de repetir.
- La conexión directa con TLS identifica mejor el destino para la revisión. Cuando se emplee un proxy o pooler, contrastar su endpoint en el plano de administración. `pg_stat_ssl` describe el tramo observado por PostgreSQL y no reemplaza la comprobación del certificado en el cliente. [Conexión a PostgreSQL en Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres) · [Modo de solo lectura de PostgreSQL 17](https://www.postgresql.org/docs/17/sql-set-transaction.html)

## 2. Consultas propuestas y aceptación

| Bloque | Objetivo | Riesgo y control | Criterio de aceptación |
| --- | --- | --- | --- |
| Q1 | Identidad, TLS, esquemas y objetos homónimos. | Conexión al destino equivocado. Verificar endpoint y detenerse ante discrepancia. | Proyecto, base, rol, versión mayor 17 y TLS acordados. Identificar objetos ajenos y cualquier homónimo. |
| Q2 | Columnas, tipos, defaults, nulabilidad y secuencias. | Literales de catálogo y salida extensa. Revisar en sesión restringida. | Forma compatible con las migraciones aplicadas, incluidos tipos con zona horaria, precisión, defaults y generación de claves. |
| Q3 | PK, UNIQUE, CHECK, FK e índices. | Definiciones sensibles y diferencias cosméticas. Comparar semántica. | Columnas, expresiones, predicados, acciones de FK y orden de los índices correctos; restricciones validadas e índices listos y válidos. |
| Q4 | Historial real de Laravel. | Una vista homónima podría ejecutar lógica al leerla. RLS podría ocultar filas. Verificar tabla ordinaria y visibilidad primero. | Cada nombre se clasifica y el orden coincide para el conjunto aplicado. Explicar faltantes, duplicados, entradas ajenas y lotes antes de migrar. |
| Q5 | Roles, membresías y privilegios efectivos o futuros. | Visibilidad parcial y exposición de nombres operativos. Usar solo información de autorización. | Laravel opera con DML mínimo, sin propiedad ni DDL. Los roles de Data API quedan sin acceso a objetos de aplicación. |
| Q6 | RLS, posibles rutas indirectas y exposición de esquemas. | Un ajuste de PostgREST en SQL puede estar ausente o diferir del activo. Confirmar en el panel tras aprobación. | Proyecto exclusivo con Data API deshabilitada, o exclusión comprobada de objetos Laravel en proyecto compartido. RLS y rutas indirectas coherentes con la política aprobada. |

### Q1 · Identidad y alcance

Repetir el encabezado al abrir una sesión o transacción nueva, incluso antes de Q4. Los comandos `SET LOCAL` afectan solo esta transacción.

```sql
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path = pg_catalog;
SET LOCAL statement_timeout = '10s';
SET LOCAL lock_timeout = '2s';
SET LOCAL idle_in_transaction_session_timeout = '30s';

SELECT current_database() AS database_name, session_user, current_user,
       inet_server_addr() AS server_address, inet_server_port() AS server_port,
       current_setting('server_version_num')::integer AS server_version_num,
       current_setting('transaction_read_only') AS read_only,
       (SELECT ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()) AS server_tls;

SELECT n.nspname AS schema_name, c.relname, c.relkind,
       pg_get_userbyid(c.relowner) AS owner,
       c.relrowsecurity AS rls, c.relforcerowsecurity AS force_rls
FROM pg_class AS c
JOIN pg_namespace AS n ON n.oid = c.relnamespace
WHERE (n.nspname = 'public' AND c.relkind IN ('r','p','v','m','f','S'))
   OR (n.nspname, c.relname) IN (('auth','users'),
                                ('supabase_migrations','schema_migrations'))
ORDER BY n.nspname, c.relname;
```

Validar `read_only=on` y que la versión numérica esté entre 170000 y 179999. Antes de revisar schemas adicionales, confirmar que pertenecen al alcance autorizado. `auth.users` y `supabase_migrations.schema_migrations` se verifican solo como objetos de catálogo. Su presencia no reemplaza a `public.users` y `public.migrations`.

### Q2 · Columnas y secuencias

El filtro `public` ayuda a detectar objetos y columnas extra. Si el proyecto es compartido, restringir por los nombres del inventario antes de exportar definiciones. Las secuencias se revisan por estructura y dependencia sin consultar sus valores actuales.

```sql
SELECT c.relname AS table_name, a.attnum AS position, a.attname AS column_name,
       format_type(a.atttypid, a.atttypmod) AS data_type,
       a.attnotnull AS not_null, a.attidentity AS identity_kind,
       a.attgenerated AS generated_kind,
       pg_get_expr(d.adbin, d.adrelid) AS default_or_generation,
       CASE WHEN a.attcollation <> 0 THEN a.attcollation::regcollation::text END AS collation
FROM pg_class AS c
JOIN pg_namespace AS n ON n.oid = c.relnamespace
JOIN pg_attribute AS a ON a.attrelid = c.oid
LEFT JOIN pg_attrdef AS d ON d.adrelid = c.oid AND d.adnum = a.attnum
WHERE n.nspname = 'public' AND c.relkind IN ('r','p')
  AND a.attnum > 0 AND NOT a.attisdropped
ORDER BY c.relname, a.attnum;

SELECT s.relname AS sequence_name, ps.seqtypid::regtype AS data_type,
       ps.seqstart, ps.seqincrement, ps.seqmin, ps.seqmax, ps.seqcache, ps.seqcycle,
       tn.nspname AS owned_by_schema, t.relname AS owned_by_table,
       a.attname AS owned_by_column, d.deptype
FROM pg_class AS s
JOIN pg_namespace AS n ON n.oid = s.relnamespace
JOIN pg_sequence AS ps ON ps.seqrelid = s.oid
LEFT JOIN pg_depend AS d ON d.classid = 'pg_class'::regclass AND d.objid = s.oid
  AND d.objsubid = 0 AND d.refclassid = 'pg_class'::regclass AND d.refobjsubid > 0
  AND d.deptype IN ('a','i')
LEFT JOIN pg_class AS t ON t.oid = d.refobjid
LEFT JOIN pg_namespace AS tn ON tn.oid = t.relnamespace
LEFT JOIN pg_attribute AS a ON a.attrelid = t.oid AND a.attnum = d.refobjsubid
WHERE n.nspname = 'public'
ORDER BY s.relname;
```

### Q3 · Restricciones y definiciones de índices

Incluye columnas y tablas referenciadas, acciones de borrado, orden de claves y predicados parciales. Los índices compuestos que sostienen FK deben compararse por definición, aunque el nombre remoto sea diferente. Confirmar nombres cuando una migración posterior use el nombre explícitamente. [Catálogo de índices de PostgreSQL 17](https://www.postgresql.org/docs/17/catalog-pg-index.html)

```sql
SELECT t.relname AS table_name, c.conname AS constraint_name, c.contype,
       c.convalidated, c.condeferrable, c.condeferred,
       fn.nspname AS referenced_schema, f.relname AS referenced_table,
       pg_get_constraintdef(c.oid) AS definition
FROM pg_constraint AS c
JOIN pg_class AS t ON t.oid = c.conrelid
JOIN pg_namespace AS n ON n.oid = t.relnamespace
LEFT JOIN pg_class AS f ON f.oid = c.confrelid
LEFT JOIN pg_namespace AS fn ON fn.oid = f.relnamespace
WHERE n.nspname = 'public' AND t.relkind IN ('r','p')
ORDER BY t.relname, c.conname;

SELECT t.relname AS table_name, i.relname AS index_name, am.amname AS method,
       x.indisprimary, x.indisunique, x.indnullsnotdistinct,
       x.indisvalid, x.indisready, x.indislive,
       pg_get_indexdef(i.oid) AS definition, pg_get_expr(x.indpred, t.oid) AS predicate
FROM pg_index AS x
JOIN pg_class AS t ON t.oid = x.indrelid
JOIN pg_namespace AS n ON n.oid = t.relnamespace
JOIN pg_class AS i ON i.oid = x.indexrelid
JOIN pg_am AS am ON am.oid = i.relam
WHERE n.nspname = 'public' AND t.relkind IN ('r','p')
ORDER BY t.relname, i.relname;
```

### Q4 · Historial real de las migraciones

Ejecutar primero el precontrol. Si el objeto está ausente, registrar historial ausente y clasificar el esquema mediante Q2/Q3. Continuar con la segunda consulta solo si es una tabla ordinaria sin herencia, las tres columnas coinciden con la referencia, son legibles y RLS está deshabilitada. Si cambia la forma o la visibilidad no está demostrada, solicitar al responsable una exportación verificada.

```sql
SELECT c.relkind, c.relrowsecurity,
       EXISTS (SELECT 1 FROM pg_inherits AS h WHERE h.inhparent = c.oid) AS has_children,
       a.attname, format_type(a.atttypid, a.atttypmod) AS data_type, a.attnotnull,
       has_column_privilege(current_user, c.oid, a.attnum, 'SELECT') AS can_read
FROM pg_class AS c
JOIN pg_namespace AS n ON n.oid = c.relnamespace
JOIN pg_attribute AS a ON a.attrelid = c.oid
WHERE n.nspname = 'public' AND c.relname = 'migrations'
  AND c.relkind = 'r'
  AND a.attnum > 0 AND NOT a.attisdropped
  AND a.attname IN ('id','migration','batch')
ORDER BY a.attnum;
```

```sql
WITH expected AS (
    SELECT migration, local_order
    FROM unnest(ARRAY[
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2026_11_19_000001_add_is_active_to_users_table',
        '2026_11_19_000002_create_activity_logs_table',
        '2026_11_19_044007_create_permission_tables',
        '2026_11_19_050001_create_campaigns_table',
        '2026_11_19_050002_create_sectors_and_delivery_points_tables',
        '2026_11_19_050003_create_guardians_and_children_tables',
        '2026_11_19_050004_create_child_guardians_table',
        '2026_11_19_050005_create_campaign_registrations_tables',
        '2026_11_19_050006_create_toy_categories_and_toys_tables',
        '2026_11_19_050007_create_inventory_balances_table',
        '2026_11_19_050008_create_suppliers_and_purchases_tables',
        '2026_11_19_050009_create_purchase_items_table',
        '2026_11_19_050010_create_purchase_receipts_tables',
        '2026_11_19_050011_create_toy_assignments_table',
        '2026_11_19_050012_create_delivery_authorizations_table',
        '2026_11_19_050013_create_deliveries_tables',
        '2026_11_19_050014_create_inventory_movements_table',
        '2026_11_19_050015_create_delivery_receipts_and_evidence_tables',
        '2026_11_19_050016_add_business_integrity_constraints',
        '2026_11_20_000001_add_c1_campaign_and_child_details',
        '2026_11_22_000001_add_inventory_catalog_fields',
        '2026_11_22_000002_support_exact_gross_purchase_prices',
        '2026_11_22_000003_allow_unsigned_delivery_receipts'
    ]::text[]) WITH ORDINALITY AS v(migration, local_order)
), actual AS (
    SELECT id, migration, batch, count(*) OVER (PARTITION BY migration) AS copies
    FROM ONLY public.migrations
)
SELECT e.local_order, COALESCE(e.migration, a.migration) AS migration,
       a.id AS recorded_id, a.batch, a.copies,
       CASE
           WHEN a.copies IS NULL THEN 'sin registrar'
           WHEN e.local_order IS NULL THEN 'fuera de la lista local'
           WHEN a.copies > 1 THEN 'duplicada'
           ELSE 'registrada'
       END AS status
FROM expected AS e
FULL JOIN actual AS a ON a.migration = e.migration
ORDER BY a.id NULLS LAST, e.local_order NULLS LAST;
```

El orden lo da `recorded_id`, no el lote como único criterio. Un registro demuestra que el nombre fue anotado. La equivalencia del objeto se verifica con Q2/Q3. Revisar lotes nulos o no positivos, registros ajenos y huecos. Una base nueva puede presentar ausencia de historial y de objetos. Una base existente con tablas pero sin historial requiere reconciliación.

### Q5 · Roles y privilegios

En las consultas filtradas, sustituir `ROL_LARAVEL_APROBADO` y `ROL_MIGRADOR_APROBADO` por nombres de roles ya autorizados, como literales SQL. Confirmar existencia y pertenencias en el resultado, sin adivinar identidades ni cambiar de rol. El alcance de pertenencia y los permisos efectivos permiten detectar herencia aunque no aparezca como un grant directo.

```sql
WITH relevant AS (
    SELECT oid, rolname FROM pg_roles
    WHERE rolname IN ('anon','authenticated','service_role','authenticator',
                      'ROL_LARAVEL_APROBADO','ROL_MIGRADOR_APROBADO', current_user)
)
SELECT r.rolname, r.rolcanlogin, r.rolsuper, r.rolbypassrls, r.rolinherit,
       r.rolcreatedb, r.rolcreaterole,
       has_database_privilege(r.oid, current_database(), 'CONNECT') AS db_connect,
       has_schema_privilege(r.oid, n.oid, 'USAGE') AS public_usage,
       has_schema_privilege(r.oid, n.oid, 'CREATE') AS public_create
FROM pg_roles AS r
JOIN relevant AS relevant_role ON relevant_role.oid = r.oid
JOIN pg_namespace AS n ON n.nspname = 'public'
ORDER BY r.rolname;

SELECT member.rolname AS member, parent.rolname AS granted_role,
       pg_has_role(member.oid, parent.oid, 'MEMBER') AS is_member,
       pg_has_role(member.oid, parent.oid, 'USAGE') AS inherited_now,
       pg_has_role(member.oid, parent.oid, 'SET') AS can_set_role
FROM pg_roles AS member
CROSS JOIN pg_roles AS parent
WHERE member.rolname IN ('anon','authenticated','service_role','authenticator',
                         'ROL_LARAVEL_APROBADO','ROL_MIGRADOR_APROBADO', current_user)
  AND member.oid <> parent.oid
  AND pg_has_role(member.oid, parent.oid, 'MEMBER')
ORDER BY member.rolname, parent.rolname;
```

```sql
WITH objects AS (
    SELECT c.oid, c.relname, c.relkind, c.relowner
    FROM pg_class AS c
    JOIN pg_namespace AS n ON n.oid = c.relnamespace
    WHERE n.nspname = 'public' AND c.relkind IN ('r','p','v','m','f','S')
), roles AS (
    SELECT oid, rolname FROM pg_roles
    WHERE rolname IN ('anon','authenticated','service_role','authenticator',
                      'ROL_LARAVEL_APROBADO','ROL_MIGRADOR_APROBADO')
)
SELECT r.rolname, o.relname, o.relkind, pg_get_userbyid(o.relowner) AS owner,
       ARRAY(SELECT v.privilege
             FROM unnest(ARRAY['SELECT','INSERT','UPDATE','DELETE','TRUNCATE',
                               'REFERENCES','TRIGGER','MAINTAIN']) AS v(privilege)
             WHERE CASE WHEN o.relkind = 'S' THEN false
                        ELSE has_table_privilege(r.oid, o.oid, v.privilege) END
       ) AS table_privileges,
       ARRAY(SELECT v.privilege
             FROM unnest(ARRAY['SELECT','INSERT','UPDATE','REFERENCES']) AS v(privilege)
             WHERE CASE WHEN o.relkind = 'S' THEN false
                        ELSE has_any_column_privilege(r.oid, o.oid, v.privilege)
                             AND NOT has_table_privilege(r.oid, o.oid, v.privilege) END
       ) AS additional_column_privileges,
       ARRAY(SELECT v.privilege
             FROM unnest(ARRAY['USAGE','SELECT','UPDATE']) AS v(privilege)
             WHERE CASE WHEN o.relkind = 'S'
                        THEN has_sequence_privilege(r.oid, o.oid, v.privilege)
                        ELSE false END
       ) AS sequence_privileges
FROM roles AS r CROSS JOIN objects AS o
ORDER BY r.rolname, o.relname;
```

```sql
SELECT pg_get_userbyid(d.defaclrole) AS creator_role,
       COALESCE(n.nspname, '(global)') AS scope, d.defaclobjtype,
       CASE WHEN a.grantee = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(a.grantee) END AS grantee,
       a.privilege_type, a.is_grantable
FROM pg_default_acl AS d
LEFT JOIN pg_namespace AS n ON n.oid = d.defaclnamespace
CROSS JOIN LATERAL aclexplode(d.defaclacl) AS a
WHERE d.defaclnamespace = 0 OR n.nspname = 'public'
ORDER BY creator_role, scope, d.defaclobjtype, grantee, a.privilege_type;
```

Comprobar `PUBLIC`, privilegios implícitos del objeto y propiedad, incluida la propiedad de secuencias. La ausencia de un registro en `pg_default_acl` deja vigentes los defaults de PostgreSQL. Para un permiso inesperado, revisar grants del objeto, roles heredados, permisos por columna y privilegios del creador. El rol de Laravel debe tener `CONNECT`, `USAGE`, secuencias y DML necesarios, sin rutas hacia privilegios del dueño o migrador. Los roles Spatie son registros de Laravel y su nombre no define privilegios PostgreSQL. [Funciones de inspección de privilegios](https://www.postgresql.org/docs/17/functions-info.html) · [Privilegios PostgreSQL](https://www.postgresql.org/docs/17/ddl-priv.html)

### Q6 · RLS, vistas, funciones y exposición

Listar políticas y su relación con la tabla, identificar vistas que puedan alcanzar datos privados y detectar funciones ejecutables por roles API. Los bloques de funciones y vistas devuelven metadatos. La revisión de cuerpos de funciones o definiciones de vistas que afecten a Laravel queda reservada al responsable autorizado.

```sql
SELECT c.relname AS table_name, c.relrowsecurity AS rls,
       c.relforcerowsecurity AS force_rls, p.policyname, p.permissive,
       p.roles, p.cmd, p.qual AS using_expression, p.with_check
FROM pg_class AS c
JOIN pg_namespace AS n ON n.oid = c.relnamespace
LEFT JOIN pg_policies AS p ON p.schemaname = n.nspname AND p.tablename = c.relname
WHERE n.nspname = 'public' AND c.relkind IN ('r','p')
ORDER BY c.relname, p.policyname;

SELECT vn.nspname AS view_schema, v.relname AS view_name, v.relkind, v.reloptions,
       bn.nspname AS source_schema, b.relname AS source_relation
FROM pg_rewrite AS rw
JOIN pg_class AS v ON v.oid = rw.ev_class
JOIN pg_namespace AS vn ON vn.oid = v.relnamespace
JOIN pg_depend AS d ON d.classid = 'pg_rewrite'::regclass AND d.objid = rw.oid
  AND d.refclassid = 'pg_class'::regclass AND d.deptype = 'n'
JOIN pg_class AS b ON b.oid = d.refobjid
JOIN pg_namespace AS bn ON bn.oid = b.relnamespace
WHERE v.relkind IN ('v','m') AND v.oid <> b.oid
  AND (vn.nspname = 'public' OR bn.nspname = 'public')
GROUP BY vn.nspname, v.relname, v.relkind, v.reloptions, bn.nspname, b.relname
ORDER BY view_schema, view_name, source_schema, source_relation;

SELECT n.nspname, p.proname, pg_get_function_identity_arguments(p.oid) AS arguments,
       p.prokind, p.prosecdef AS security_definer, pg_get_userbyid(p.proowner) AS owner,
       r.rolname, has_schema_privilege(r.oid, n.oid, 'USAGE') AS schema_usage,
       has_function_privilege(r.oid, p.oid, 'EXECUTE') AS can_execute
FROM pg_proc AS p
JOIN pg_namespace AS n ON n.oid = p.pronamespace
CROSS JOIN pg_roles AS r
WHERE n.nspname = 'public'
  AND r.rolname IN ('anon','authenticated','service_role','authenticator')
ORDER BY n.nspname, p.proname, arguments, r.rolname;

SELECT current_setting('pgrst.db_schemas', true) AS session_schema_hint;

SELECT COALESCE(d.datname, '(todas)') AS database_name,
       COALESCE(r.rolname::text, '(todos)') AS role_name, s.setting
FROM pg_db_role_setting AS dr
LEFT JOIN pg_database AS d ON d.oid = dr.setdatabase
LEFT JOIN pg_roles AS r ON r.oid = dr.setrole
CROSS JOIN LATERAL unnest(dr.setconfig) AS s(setting)
WHERE (dr.setdatabase = 0 OR d.datname = current_database())
  AND split_part(s.setting, '=', 1) = 'pgrst.db_schemas'
ORDER BY database_name, role_name;

SELECT pubname, schemaname, tablename
FROM pg_publication_tables
WHERE schemaname = 'public'
ORDER BY pubname, tablename;

ROLLBACK;
```

Después de Q6, contrastar con el panel autorizado si Data API está habilitada, sus esquemas expuestos, la opción de exposición automática y publicaciones Realtime. Ausencia de ajustes SQL visibles deja ese resultado indeterminado. Repetir los filtros para todos los esquemas aprobados como expuestos, revisar cadenas de vistas y funciones que accedan a `public` y comprobar su propiedad, permisos y RLS. Las políticas de tabla no cubren funciones, y las vistas de propietario y las funciones `SECURITY DEFINER` requieren revisión específica. Si otros consumidores dependen de Data API, cualquier desactivación es una decisión posterior. [Seguridad de Data API](https://supabase.com/docs/guides/api/securing-your-api) · [RLS en Supabase](https://supabase.com/docs/guides/database/postgres/row-level-security)

## 3. Comparación y conflictos previstos

| Señal | Interpretación y acción posterior |
| --- | --- |
| No existe `public.migrations` ni hay objetos de la aplicación | Candidato a esquema limpio. Confirmar proyecto, ACL y alcance, respaldar y ensayar los 26 archivos en un destino autorizado antes del cambio. |
| Existen `users`, `sessions`, `cache`, tablas de Spatie u otras del inventario sin su entrada correspondiente | Riesgo de colisión de nombre o de propiedad. Determinar consumidores y equivalencia estructural. No marcar como aplicada ni recrear una tabla por el solo hecho de que exista. |
| Historial registrado y faltan columnas, índices o restricciones | Deriva. Revisar versión de los artefactos y lote, incluidas restricciones con nombre explícito. No continuar hasta aprobar una reconciliación. |
| RUT o códigos duplicados, referencias cruzadas, saldos fuera de rango o filas incompatibles con índices parciales y CHECK | El catálogo solo demuestra estructura. Preparar verificaciones agregadas de datos y el plan de conciliación en un paso autorizado, sin extraer identificadores personales. |
| Exposición mediante REST/GraphQL, grants a roles API, Realtime o funciones/vistas indirectas | Confirmar consumidores y reducir exposición antes de habilitar tráfico. Para Laravel, probar su rol SQL con las políticas que se apliquen. |
| Base existente con aplicación previa y lote no reversible | Mantener versiones compatibles y ensayo de retorno. El precio bruto exacto puede incumplir la regla anterior de IVA y volver a exigir firma puede fallar con comprobantes sin firma. |
| Base fuera de PostgreSQL 17, schema inesperado, conexión TLS distinta o rol de ejecución propietario | Detenerse y revisar compatibilidad y privilegios antes de usar el plan de producción. |

Registrar por objeto `esperado`, `observado`, `evidencia`, `clasificación` y `decisión`. Clasificar por migración como pendiente, equivalente verificada, aplicada con diferencias o en conflicto. La referencia de Laravel es `public` y las relaciones de campañas, compras, inventario, entregas y evidencias requieren sus restricciones, no solo las tablas. Sesiones y caché pueden usar PostgreSQL y los archivos siguen sujetos a la autorización y al volumen privado de Laravel. [Plan D3](preparacion-produccion-d3.md)

## 4. Respaldo y restauración antes de migrar

1. Acordar RPO, RTO, autorización, ventana, alcance de datos, cifrado, custodios y retención. El inventario de solo esquema ayuda a reconciliar objetos. Un respaldo recuperable incluye datos, historial, ACL, secuencias, configuración, archivos privados y acceso a las versiones aprobadas de claves. Confirmar en el panel plan, retención real, último punto disponible y capacidad de PITR. [Respaldos de Supabase](https://supabase.com/docs/guides/platform/backups)
2. En una ventana autorizada, coordinar la pausa de escrituras de Laravel y otros consumidores, o usar una estrategia consistente de versiones ya probada. Registrar fecha UTC, versión de artefactos, punto de restauración PostgreSQL y manifiesto cifrado del volumen privado asociado. Si se autoriza copia lógica, usar un cliente compatible y un rol de backup aprobado que pueda capturar con visibilidad completa, incluidas tablas con RLS. Verificar salida sin errores, suma SHA-256 y catálogo del archivo con `pg_restore --list` si se usa un formato de archivo compatible. La copia lógica de una sola base no captura por sí sola los roles globales ni sus credenciales. Registrar requisitos de recreación con el custodio y validar datos en una restauración de ensayo. [pg_dump de PostgreSQL 17](https://www.postgresql.org/docs/17/app-pgdump.html)
3. Inventariar y copiar por separado firmas, fotos de entrega y del catálogo, con manifiesto, fecha del punto de corte y sumas. Conservar las versiones de clave necesarias para descifrar datos y verificar búsquedas HMAC a través del gestor autorizado. Los objetos binarios no están en las copias de PostgreSQL. Una copia diaria de Supabase tampoco incluye contraseñas de roles personalizados. [Alcance de los respaldos](https://supabase.com/docs/guides/platform/backups)
4. Restaurar en destino aislado previamente autorizado, con salida de correo y acceso público deshabilitados. Comprobar los hashes de artefactos, verificar historial, FKs y CHECK, secuencias, grant efectivo, conteos de control, saldos, referencias a archivos y sumas de evidencias. Probar descifrado, búsqueda, lectura privada y flujo crítico con una identidad aprobada. Verificar que las sesiones y tokens restaurados no se reutilicen al reabrir. Registrar pérdidas y tiempos medidos y compararlos con el RPO/RTO. Conservar evidencia sanitizada del ensayo.
5. Autorizar una eventual ventana de migración solo después de un ensayo aprobado. Si falla el corte, conservar el estado actual y restaurar en aislamiento antes de considerar sustituir el destino. Conciliar operaciones posteriores al punto recuperado y pedir autorización explícita para reapuntar tráfico o restaurar sobre una base con datos.

## 5. Autorizaciones independientes

| Operación | Permiso o aprobación |
| --- | --- |
| Cualquier conexión remota, Q1–Q6 y consulta al panel | Autorizar proyecto, endpoint, identidad observadora y alcance exacto. Q4 requiere SELECT acotado al historial y visibilidad completa. El panel requiere acceso de lectura al proyecto. |
| Exportar definiciones o revisar información adicional | Aprobar alcance de archivos, almacenamiento y sanitización. Si faltan datos de catálogo o ACL, pedir al administrador la evidencia necesaria. |
| Validaciones que leen filas, pruebas de API con identidades reales o revisión de archivos | Aprobar propósito, identidad, manejo de datos y destino. Estas operaciones quedan fuera de las consultas preparadas. |
| Copia lógica con datos, snapshots del volumen, PITR o restauración | Aprobar permisos de backup y acceso a datos y claves. Una restauración escribe, incluso en preproducción. Crear el destino aislado o restaurar en sitio requiere autorización específica. |
| DDL, migraciones, cambios de ownership, grants, defaults, RLS, Data API, Realtime, seeders y primer administrador | Aprobación explícita de cada plan, responsable, entorno y ventana. Usar un rol separado para migración y una reversión ensayada. |
| Publicaciones, despliegue, DNS y tráfico | Aprobación de salida independiente, conforme a D3. |

## Anexo · Inventario esperado de PostgreSQL 17

Se incluyen todas las columnas del catálogo local de referencia. `?` indica columna anulable. `P` es clave primaria, `U` es restricción única y `C` es CHECK. Las FK se expresan como columnas → tabla destino y política de borrado explícita si aparece en el catálogo. Los índices enumerados en la última columna excluyen los que existen para respaldar PK y restricciones únicas. Las definiciones completas se determinan con Q2/Q3 y los archivos de [migraciones](../backend/database/migrations). Columnas como `sessions.user_id` y las referencias polimórficas de Spatie pueden estar indexadas sin FK, conforme al diseño local.

| Tabla | Columnas y tipos | Restricciones y relaciones | Índices adicionales |
| --- | --- | --- | --- |
| `activity_logs` | `id bigint`, `actor_user_id bigint?`, `event varchar(120)`, `subject_type varchar(255)?`, `subject_id bigint?`, `metadata json?`, `created_at timestamp(0) with time zone` | `activity_logs_pkey` (P) `(id)`<br>`(actor_user_id) → users(id) / SET NULL` | `activity_logs_actor_user_id_index` `(actor_user_id)`<br>`activity_logs_event_created_at_index` `(event, created_at)`<br>`activity_logs_subject_type_subject_id_index` `(subject_type, subject_id)` |
| `cache` | `key varchar(255)`, `value text`, `expiration bigint` | `cache_pkey` (P) `(key)` | `cache_expiration_index` `(expiration)` |
| `cache_locks` | `key varchar(255)`, `owner varchar(255)`, `expiration bigint` | `cache_locks_pkey` (P) `(key)` | `cache_locks_expiration_index` `(expiration)` |
| `campaign_code_counters` | `campaign_id bigint`, `last_number integer`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `campaign_code_counter_number_check` (C), `campaign_code_counters_pkey` (P) `(campaign_id)`<br>`(campaign_id) → campaigns(id) / CASCADE` | — |
| `campaign_registrations` | `id bigint`, `campaign_id bigint`, `child_id bigint`, `delivery_point_id bigint`, `sequence_number integer`, `code varchar(32)`, `status varchar(255)`, `registered_at timestamp(0) with time zone`, `cancelled_at timestamp(0) with time zone?`, `cancellation_reason varchar(500)?`, `created_by bigint?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `campaign_registration_cancel_check` (C), `campaign_registration_sequence_check` (C), `campaign_registrations_campaign_id_child_id_unique` (U) `(campaign_id, child_id)`, `campaign_registrations_campaign_id_sequence_number_unique` (U) `(campaign_id, sequence_number)`, `campaign_registrations_code_unique` (U) `(code)`, `campaign_registrations_id_child_id_unique` (U) `(id, child_id)`, `campaign_registrations_id_delivery_point_id_unique` (U) `(id, delivery_point_id)`, `campaign_registrations_pkey` (P) `(id)`, `campaign_registrations_status_check` (C)<br>`(campaign_id) → campaigns(id) / RESTRICT`, `(child_id) → children(id) / RESTRICT`, `(created_by) → users(id) / RESTRICT`, `(delivery_point_id) → delivery_points(id) / RESTRICT` | `campaign_registrations_campaign_id_status_index` `(campaign_id, status)`<br>`campaign_registrations_child_id_status_index` `(child_id, status)`<br>`campaign_registrations_created_by_index` `(created_by)`<br>`campaign_registrations_delivery_point_id_status_index` `(delivery_point_id, status)` |
| `campaigns` | `id bigint`, `name varchar(120)`, `year smallint`, `starts_on date?`, `ends_on date?`, `status varchar(255)`, `created_by bigint?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?`, `description text?` | `campaigns_dates_check` (C), `campaigns_pkey` (P) `(id)`, `campaigns_status_check` (C), `campaigns_year_check` (C), `campaigns_year_unique` (U) `(year)`<br>`(created_by) → users(id) / RESTRICT` | `campaigns_created_by_index` `(created_by)` |
| `child_guardians` | `id bigint`, `child_id bigint`, `guardian_id bigint`, `relationship varchar(40)`, `is_primary boolean`, `authorized_to_collect boolean`, `ended_at timestamp(0) with time zone?`, `created_by bigint?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `child_guardians_id_child_id_guardian_id_unique` (U) `(id, child_id, guardian_id)`, `child_guardians_pkey` (P) `(id)`<br>`(child_id) → children(id) / RESTRICT`, `(created_by) → users(id) / RESTRICT`, `(guardian_id) → guardians(id) / RESTRICT` | `child_guardians_child_id_index` `(child_id)`<br>`child_guardians_created_by_index` `(created_by)`<br>`child_guardians_guardian_id_ended_at_index` `(guardian_id, ended_at)`<br>`child_guardians_one_current_pair_unique` (único) `(child_id, guardian_id) WHERE (ended_at IS NULL)`<br>`child_guardians_one_current_primary_unique` (único) `(child_id) WHERE ((is_primary = true) AND (ended_at IS NULL))` |
| `children` | `id bigint`, `first_name varchar(100)`, `last_name varchar(100)`, `second_last_name varchar(100)?`, `birth_date date`, `rut_ciphertext text?`, `rut_hmac char(64)?`, `status varchar(255)`, `duplicate_review_status varchar(255)`, `duplicate_reviewed_by bigint?`, `possible_duplicate_of bigint?`, `duplicate_reviewed_at timestamp(0) with time zone?`, `created_by bigint?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?`, `sex varchar(20)?`, `address varchar(255)?`, `sector_id bigint?`, `observations text?` | `children_duplicate_review_status_check` (C), `children_id_birth_date_unique` (U) `(id, birth_date)`, `children_pkey` (P) `(id)`, `children_rut_hmac_check` (C), `children_rut_pair_check` (C), `children_status_check` (C)<br>`(created_by) → users(id) / RESTRICT`, `(duplicate_reviewed_by) → users(id) / RESTRICT`, `(possible_duplicate_of) → children(id) / RESTRICT`, `(sector_id) → sectors(id) / RESTRICT` | `children_birth_date_status_index` `(birth_date, status)`<br>`children_created_by_index` `(created_by)`<br>`children_duplicate_review_status_created_at_index` `(duplicate_review_status, created_at)`<br>`children_duplicate_reviewed_by_index` `(duplicate_reviewed_by)`<br>`children_last_name_first_name_birth_date_index` `(last_name, first_name, birth_date)`<br>`children_possible_duplicate_of_index` `(possible_duplicate_of)`<br>`children_rut_hmac_unique` (único) `(rut_hmac) WHERE (rut_hmac IS NOT NULL)`<br>`children_sector_id_index` `(sector_id)` |
| `deliveries` | `id bigint`, `campaign_registration_id bigint`, `child_id bigint`, `status varchar(255)`, `recipient_type varchar(255)`, `receiver_guardian_id bigint?`, `receiver_guardian_link_id bigint?`, `delivery_authorization_id bigint?`, `recipient_name_snapshot varchar(200)`, `delivered_by bigint`, `delivered_at timestamp(0) with time zone`, `voided_by bigint?`, `void_approved_by bigint?`, `voided_at timestamp(0) with time zone?`, `void_reason varchar(1000)?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `deliveries_delivery_authorization_id_unique` (U) `(delivery_authorization_id)`, `deliveries_id_campaign_registration_id_unique` (U) `(id, campaign_registration_id)`, `deliveries_pkey` (P) `(id)`, `deliveries_recipient_fields_check` (C), `deliveries_recipient_type_check` (C), `deliveries_status_check` (C), `deliveries_void_fields_check` (C), `delivery_recipient_snapshot_check` (C)<br>`(delivery_authorization_id, campaign_registration_id) → delivery_authorizations(id, campaign_registration_id) / RESTRICT`, `(campaign_registration_id) → campaign_registrations(id) / RESTRICT`, `(delivered_by) → users(id) / RESTRICT`, `(delivery_authorization_id) → delivery_authorizations(id) / RESTRICT`, `(receiver_guardian_link_id, child_id, receiver_guardian_id) → child_guardians(id, child_id, guardian_id) / RESTRICT`, `(receiver_guardian_id) → guardians(id) / RESTRICT`, `(campaign_registration_id, child_id) → campaign_registrations(id, child_id) / RESTRICT`, `(void_approved_by) → users(id) / RESTRICT`, `(voided_by) → users(id) / RESTRICT` | `deliveries_campaign_registration_id_status_index` `(campaign_registration_id, status)`<br>`deliveries_delivered_by_delivered_at_index` `(delivered_by, delivered_at)`<br>`deliveries_one_current_per_registration_unique` (único) `(campaign_registration_id) WHERE ((status)::text = 'entregada'::text)`<br>`deliveries_receiver_guardian_id_delivered_at_index` `(receiver_guardian_id, delivered_at)`<br>`deliveries_void_approved_by_index` `(void_approved_by)`<br>`deliveries_voided_by_index` `(voided_by)` |
| `delivery_authorizations` | `id bigint`, `campaign_registration_id bigint`, `authorizing_guardian_id bigint`, `method varchar(255)`, `authorized_person_name varchar(200)`, `code_hmac char(64)?`, `authorized_person_rut_ciphertext text`, `authorized_person_rut_hmac char(64)`, `failed_attempts smallint`, `expires_at timestamp(0) with time zone?`, `locked_at timestamp(0) with time zone?`, `consumed_at timestamp(0) with time zone?`, `documented_by bigint?`, `documented_at timestamp(0) with time zone?`, `documentation_reference varchar(500)?`, `issued_by bigint`, `revoked_at timestamp(0) with time zone?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `delivery_authorization_attempts_check` (C), `delivery_authorizations_code_hmac_unique` (U) `(code_hmac)`, `delivery_authorizations_id_campaign_registration_id_unique` (U) `(id, campaign_registration_id)`, `delivery_authorizations_method_check` (C), `delivery_authorizations_method_fields_check` (C), `delivery_authorizations_person_rut_check` (C), `delivery_authorizations_pkey` (P) `(id)`<br>`(authorizing_guardian_id) → guardians(id) / RESTRICT`, `(campaign_registration_id) → campaign_registrations(id) / RESTRICT`, `(documented_by) → users(id) / RESTRICT`, `(issued_by) → users(id) / RESTRICT` | `delivery_authorizations_authorizing_guardian_id_index` `(authorizing_guardian_id)`<br>`delivery_authorizations_campaign_registration_id_revoked_at_con` `(campaign_registration_id, revoked_at, consumed_at)`<br>`delivery_authorizations_documented_by_index` `(documented_by)`<br>`delivery_authorizations_issued_by_index` `(issued_by)` |
| `delivery_evidence` | `id bigint`, `delivery_id bigint`, `storage_key varchar(500)`, `sha256 char(64)`, `mime_type varchar(100)`, `size_bytes integer`, `uploaded_by bigint`, `created_at timestamp(0) with time zone` | `delivery_evidence_image_mime_check` (C), `delivery_evidence_pkey` (P) `(id)`, `delivery_evidence_sha256_check` (C), `delivery_evidence_size_check` (C), `delivery_evidence_storage_key_unique` (U) `(storage_key)`<br>`(delivery_id) → deliveries(id) / RESTRICT`, `(uploaded_by) → users(id) / RESTRICT` | `delivery_evidence_delivery_id_created_at_index` `(delivery_id, created_at)`<br>`delivery_evidence_uploaded_by_index` `(uploaded_by)` |
| `delivery_items` | `id bigint`, `delivery_id bigint`, `campaign_registration_id bigint`, `toy_assignment_id bigint`, `quantity integer`, `toy_name_snapshot varchar(180)`, `toy_sku_snapshot varchar(64)`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `delivery_item_quantity_check` (C), `delivery_items_delivery_id_toy_assignment_id_unique` (U) `(delivery_id, toy_assignment_id)`, `delivery_items_pkey` (P) `(id)`<br>`(toy_assignment_id, campaign_registration_id) → toy_assignments(id, campaign_registration_id) / RESTRICT`, `(delivery_id, campaign_registration_id) → deliveries(id, campaign_registration_id) / RESTRICT` | `delivery_items_delivery_id_campaign_registration_id_index` `(delivery_id, campaign_registration_id)`<br>`delivery_items_toy_assignment_id_index` `(toy_assignment_id)` |
| `delivery_points` | `id bigint`, `sector_id bigint`, `code varchar(40)`, `name varchar(160)`, `address varchar(255)?`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `delivery_points_code_unique` (U) `(code)`, `delivery_points_id_sector_id_unique` (U) `(id, sector_id)`, `delivery_points_pkey` (P) `(id)`, `delivery_points_sector_id_name_unique` (U) `(sector_id, name)`<br>`(sector_id) → sectors(id) / RESTRICT` | `delivery_points_sector_id_is_active_index` `(sector_id, is_active)` |
| `delivery_receipts` | `id bigint`, `delivery_id bigint`, `receipt_uuid uuid`, `registration_code_snapshot varchar(32)`, `child_name_snapshot varchar(305)`, `recipient_name_snapshot varchar(200)`, `recipient_type varchar(255)`, `staff_name_snapshot varchar(200)`, `delivered_at timestamp(0) with time zone`, `items_snapshot jsonb`, `signature_storage_key text?`, `signature_mime_type varchar(100)?`, `signature_sha256 char(64)?`, `created_by bigint`, `created_at timestamp(0) with time zone` | `delivery_receipts_delivery_id_unique` (U) `(delivery_id)`, `delivery_receipts_pkey` (P) `(id)`, `delivery_receipts_receipt_uuid_unique` (U) `(receipt_uuid)`, `delivery_receipts_recipient_type_check` (C), `delivery_receipts_sha256_check` (C), `delivery_receipts_signature_bundle_check` (C), `delivery_receipts_signature_mime_check` (C), `delivery_receipts_snapshot_check` (C)<br>`(created_by) → users(id) / RESTRICT`, `(delivery_id) → deliveries(id) / RESTRICT` | `delivery_receipts_created_by_index` `(created_by)`<br>`delivery_receipts_delivered_at_index` `(delivered_at)` |
| `failed_jobs` | `id bigint`, `uuid varchar(255)`, `connection text`, `queue text`, `payload text`, `exception text`, `failed_at timestamp(0) without time zone` | `failed_jobs_pkey` (P) `(id)`, `failed_jobs_uuid_unique` (U) `(uuid)` | — |
| `guardians` | `id bigint`, `first_name varchar(100)`, `last_name varchar(100)`, `second_last_name varchar(100)?`, `rut_ciphertext text`, `rut_hmac char(64)`, `phone_ciphertext text?`, `email_ciphertext text?`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `guardians_pkey` (P) `(id)`, `guardians_rut_hmac_check` (C), `guardians_rut_hmac_unique` (U) `(rut_hmac)` | `guardians_last_name_first_name_index` `(last_name, first_name)` |
| `inventory_balances` | `id bigint`, `toy_id bigint`, `delivery_point_id bigint`, `on_hand_quantity bigint`, `reserved_quantity bigint`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?`, `minimum_quantity integer` | `inventory_balance_quantities_check` (C), `inventory_balances_id_delivery_point_id_unique` (U) `(id, delivery_point_id)`, `inventory_balances_pkey` (P) `(id)`, `inventory_balances_toy_id_delivery_point_id_unique` (U) `(toy_id, delivery_point_id)`, `inventory_minimum_check` (C)<br>`(delivery_point_id) → delivery_points(id) / RESTRICT`, `(toy_id) → toys(id) / RESTRICT` | `inventory_balances_delivery_point_id_toy_id_index` `(delivery_point_id, toy_id)` |
| `inventory_movements` | `id bigint`, `inventory_balance_id bigint`, `movement_type varchar(255)`, `on_hand_delta bigint`, `reserved_delta bigint`, `on_hand_after bigint`, `reserved_after bigint`, `purchase_receipt_item_id bigint?`, `toy_assignment_id bigint?`, `delivery_id bigint?`, `reversal_of_movement_id bigint?`, `idempotency_key uuid`, `reason varchar(1000)?`, `created_by bigint`, `occurred_at timestamp(0) with time zone` | `inventory_movements_after_check` (C), `inventory_movements_delta_check` (C), `inventory_movements_idempotency_key_unique` (U) `(idempotency_key)`, `inventory_movements_movement_type_check` (C), `inventory_movements_pkey` (P) `(id)`, `inventory_movements_purchase_receipt_item_id_unique` (U) `(purchase_receipt_item_id)`, `inventory_movements_reason_check` (C), `inventory_movements_reversal_of_movement_id_unique` (U) `(reversal_of_movement_id)`, `inventory_movements_reversal_source_unique` (U) `(id, inventory_balance_id, toy_assignment_id, delivery_id)`, `inventory_movements_source_check` (C)<br>`(created_by) → users(id) / RESTRICT`, `(delivery_id) → deliveries(id) / RESTRICT`, `(inventory_balance_id) → inventory_balances(id) / RESTRICT`, `(purchase_receipt_item_id) → purchase_receipt_items(id) / RESTRICT`, `(reversal_of_movement_id) → inventory_movements(id) / RESTRICT`, `(reversal_of_movement_id, inventory_balance_id, toy_assignment_id, delivery_id) → inventory_movements(id, inventory_balance_id, toy_assignment_id, delivery_id) / RESTRICT`, `(toy_assignment_id) → toy_assignments(id) / RESTRICT` | `inventory_movements_created_by_index` `(created_by)`<br>`inventory_movements_delivery_id_movement_type_index` `(delivery_id, movement_type)`<br>`inventory_movements_inventory_balance_id_occurred_at_index` `(inventory_balance_id, occurred_at)`<br>`inventory_movements_toy_assignment_id_movement_type_index` `(toy_assignment_id, movement_type)` |
| `job_batches` | `id varchar(255)`, `name varchar(255)`, `total_jobs integer`, `pending_jobs integer`, `failed_jobs integer`, `failed_job_ids text`, `options text?`, `cancelled_at integer?`, `created_at integer`, `finished_at integer?` | `job_batches_pkey` (P) `(id)` | — |
| `jobs` | `id bigint`, `queue varchar(255)`, `payload text`, `attempts smallint`, `reserved_at integer?`, `available_at integer`, `created_at integer` | `jobs_pkey` (P) `(id)` | `jobs_queue_index` `(queue)` |
| `migrations` | `id integer`, `migration varchar(255)`, `batch integer` | `migrations_pkey` (P) `(id)` | — |
| `model_has_permissions` | `permission_id bigint`, `model_type varchar(255)`, `model_id bigint` | `model_has_permissions_pkey` (P) `(permission_id, model_id, model_type)`<br>`(permission_id) → permissions(id) / CASCADE` | `model_has_permissions_model_id_model_type_index` `(model_id, model_type)` |
| `model_has_roles` | `role_id bigint`, `model_type varchar(255)`, `model_id bigint` | `model_has_roles_pkey` (P) `(role_id, model_id, model_type)`<br>`(role_id) → roles(id) / CASCADE` | `model_has_roles_model_id_model_type_index` `(model_id, model_type)` |
| `password_reset_tokens` | `email varchar(255)`, `token varchar(255)`, `created_at timestamp(0) without time zone?` | `password_reset_tokens_pkey` (P) `(email)` | — |
| `permissions` | `id bigint`, `name varchar(255)`, `guard_name varchar(255)`, `created_at timestamp(0) without time zone?`, `updated_at timestamp(0) without time zone?` | `permissions_name_guard_name_unique` (U) `(name, guard_name)`, `permissions_pkey` (P) `(id)` | — |
| `purchase_items` | `id bigint`, `purchase_id bigint`, `toy_id bigint`, `ordered_quantity integer`, `received_quantity integer`, `unit_net_price_clp bigint`, `vat_rate_basis_points smallint`, `unit_vat_clp bigint`, `unit_total_clp bigint`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?`, `price_basis varchar(255)` | `purchase_item_money_check` (C), `purchase_item_quantities_check` (C), `purchase_item_vat_check` (C), `purchase_items_id_purchase_id_unique` (U) `(id, purchase_id)`, `purchase_items_pkey` (P) `(id)`, `purchase_items_price_basis_check` (C), `purchase_items_purchase_id_toy_id_unique` (U) `(purchase_id, toy_id)`<br>`(purchase_id) → purchases(id) / RESTRICT`, `(toy_id) → toys(id) / RESTRICT` | `purchase_items_toy_id_purchase_id_index` `(toy_id, purchase_id)` |
| `purchase_receipt_items` | `id bigint`, `purchase_receipt_id bigint`, `purchase_item_id bigint`, `purchase_id bigint`, `quantity integer`, `posted_at timestamp(0) with time zone?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `purchase_receipt_item_quantity_check` (C), `purchase_receipt_items_pkey` (P) `(id)`, `purchase_receipt_items_purchase_receipt_id_purchase_item_id_uni` (U) `(purchase_receipt_id, purchase_item_id)`<br>`(purchase_item_id, purchase_id) → purchase_items(id, purchase_id) / RESTRICT`, `(purchase_receipt_id, purchase_id) → purchase_receipts(id, purchase_id) / RESTRICT` | `purchase_receipt_items_purchase_item_id_posted_at_index` `(purchase_item_id, posted_at)`<br>`purchase_receipt_items_purchase_item_id_purchase_id_index` `(purchase_item_id, purchase_id)`<br>`purchase_receipt_items_purchase_receipt_id_purchase_id_index` `(purchase_receipt_id, purchase_id)` |
| `purchase_receipts` | `id bigint`, `purchase_id bigint`, `delivery_point_id bigint`, `received_by bigint`, `document_reference varchar(100)?`, `received_at timestamp(0) with time zone`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `purchase_receipts_id_purchase_id_unique` (U) `(id, purchase_id)`, `purchase_receipts_pkey` (P) `(id)`<br>`(delivery_point_id) → delivery_points(id) / RESTRICT`, `(purchase_id) → purchases(id) / RESTRICT`, `(received_by) → users(id) / RESTRICT` | `purchase_receipts_delivery_point_id_index` `(delivery_point_id)`<br>`purchase_receipts_purchase_id_received_at_index` `(purchase_id, received_at)`<br>`purchase_receipts_received_by_index` `(received_by)` |
| `purchases` | `id bigint`, `campaign_id bigint`, `supplier_id bigint`, `created_by bigint`, `document_reference varchar(100)?`, `ordered_on date?`, `status varchar(255)`, `notes text?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `purchases_pkey` (P) `(id)`, `purchases_status_check` (C)<br>`(campaign_id) → campaigns(id) / RESTRICT`, `(created_by) → users(id) / RESTRICT`, `(supplier_id) → suppliers(id) / RESTRICT` | `purchases_campaign_id_status_index` `(campaign_id, status)`<br>`purchases_created_by_index` `(created_by)`<br>`purchases_supplier_id_ordered_on_index` `(supplier_id, ordered_on)` |
| `role_has_permissions` | `permission_id bigint`, `role_id bigint` | `role_has_permissions_pkey` (P) `(permission_id, role_id)`<br>`(permission_id) → permissions(id) / CASCADE`, `(role_id) → roles(id) / CASCADE` | — |
| `roles` | `id bigint`, `name varchar(255)`, `guard_name varchar(255)`, `created_at timestamp(0) without time zone?`, `updated_at timestamp(0) without time zone?` | `roles_name_guard_name_unique` (U) `(name, guard_name)`, `roles_pkey` (P) `(id)` | — |
| `sectors` | `id bigint`, `code varchar(40)`, `name varchar(120)`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `sectors_code_unique` (U) `(code)`, `sectors_name_unique` (U) `(name)`, `sectors_pkey` (P) `(id)` | — |
| `sessions` | `id varchar(255)`, `user_id bigint?`, `ip_address varchar(45)?`, `user_agent text?`, `payload text`, `last_activity integer` | `sessions_pkey` (P) `(id)` | `sessions_last_activity_index` `(last_activity)`<br>`sessions_user_id_index` `(user_id)` |
| `suppliers` | `id bigint`, `legal_name varchar(180)`, `rut_ciphertext text?`, `rut_hmac char(64)?`, `contact_email_ciphertext text?`, `contact_phone_ciphertext text?`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `suppliers_pkey` (P) `(id)`, `suppliers_rut_hmac_check` (C), `suppliers_rut_hmac_unique` (U) `(rut_hmac)`, `suppliers_rut_pair_check` (C) | `suppliers_legal_name_is_active_index` `(legal_name, is_active)` |
| `toy_assignments` | `id bigint`, `campaign_registration_id bigint`, `delivery_point_id bigint`, `inventory_balance_id bigint`, `quantity integer`, `status varchar(255)`, `assigned_by bigint`, `cancelled_by bigint?`, `reserved_at timestamp(0) with time zone`, `cancelled_at timestamp(0) with time zone?`, `cancellation_reason varchar(500)?`, `delivered_at timestamp(0) with time zone?`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `toy_assignment_cancel_check` (C), `toy_assignment_quantity_check` (C), `toy_assignments_id_campaign_registration_id_unique` (U) `(id, campaign_registration_id)`, `toy_assignments_pkey` (P) `(id)`, `toy_assignments_status_check` (C)<br>`(assigned_by) → users(id) / RESTRICT`, `(inventory_balance_id, delivery_point_id) → inventory_balances(id, delivery_point_id) / RESTRICT`, `(cancelled_by) → users(id) / RESTRICT`, `(campaign_registration_id, delivery_point_id) → campaign_registrations(id, delivery_point_id) / RESTRICT` | `toy_assignments_assigned_by_index` `(assigned_by)`<br>`toy_assignments_campaign_registration_id_status_index` `(campaign_registration_id, status)`<br>`toy_assignments_cancelled_by_index` `(cancelled_by)`<br>`toy_assignments_delivery_point_id_index` `(delivery_point_id)`<br>`toy_assignments_inventory_balance_id_status_index` `(inventory_balance_id, status)`<br>`toy_assignments_one_active_toy_unique` (único) `(campaign_registration_id, inventory_balance_id) WHERE ((status)::text = ANY ((ARRAY['reservado'::character varying, 'entregado'::character varying])::text[]))` |
| `toy_categories` | `id bigint`, `parent_id bigint?`, `name varchar(120)`, `description varchar(500)?`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?` | `toy_categories_parent_id_name_unique` (U) `(parent_id, name)`, `toy_categories_pkey` (P) `(id)`<br>`(parent_id) → toy_categories(id) / RESTRICT` | `toy_categories_parent_id_index` `(parent_id)`<br>`toy_categories_root_name_unique` (único) `(name) WHERE (parent_id IS NULL)` |
| `toys` | `id bigint`, `toy_category_id bigint`, `sku varchar(64)`, `name varchar(180)`, `description varchar(1000)?`, `recommended_age_min smallint?`, `recommended_age_max smallint?`, `is_active boolean`, `created_at timestamp(0) with time zone?`, `updated_at timestamp(0) with time zone?`, `recommended_sex varchar(255)`, `unit_cost numeric(12,2)?`, `photo_path varchar(255)?` | `toy_age_range_check` (C), `toys_pkey` (P) `(id)`, `toys_recommended_sex_check` (C), `toys_sku_unique` (U) `(sku)`, `toys_unit_cost_check` (C)<br>`(toy_category_id) → toy_categories(id) / RESTRICT` | `toys_recommended_age_min_recommended_age_max_index` `(recommended_age_min, recommended_age_max)`<br>`toys_toy_category_id_is_active_index` `(toy_category_id, is_active)` |
| `users` | `id bigint`, `name varchar(255)`, `email varchar(255)`, `email_verified_at timestamp(0) without time zone?`, `password varchar(255)`, `remember_token varchar(100)?`, `created_at timestamp(0) without time zone?`, `updated_at timestamp(0) without time zone?`, `is_active boolean` | `users_email_unique` (U) `(email)`, `users_pkey` (P) `(id)` | `users_is_active_index` `(is_active)` |
