# D4.2 — Resultado de la verificación de Supabase

**Estado** · Detenida en la comprobación previa. La configuración local apunta a un pooler asociado por su usuario al proyecto autorizado `tsomaylcaqawyoyvpnuh`, pero la única identidad PostgreSQL identificada en esa configuración pertenece a una categoría excluida para esta inspección. No se pudo acreditar un rol observador con privilegios mínimos.

## 1. Proyecto, endpoint y base

| Comprobación | Resultado |
| --- | --- |
| Proyecto autorizado | `tsomaylcaqawyoyvpnuh`, confirmado como alcance por la instrucción de D4.2. La referencia coincide con el sufijo del usuario del pooler en la configuración local. |
| Endpoint | Se identificó un pooler de Supabase en la configuración local. La correspondencia del endpoint con el proyecto se mantiene pendiente de confirmación por el responsable y de verificación efectiva con TLS. |
| Base | La configuración local declara la base `postgres`. La identidad efectiva del servidor, la base y la versión siguen sin verificar. |

La comprobación local leyó la configuración sin inicializar Laravel ni reproducir valores de conexión. No se abrió ninguna sesión remota.

## 2. Rol y permisos

**Rol utilizado en Supabase** · Ninguno. La identidad PostgreSQL disponible en la configuración local quedó excluida por las reglas de D4.2. No se identificó un perfil de conexión observador ni acreditación local de sus privilegios. Esto deja abierta la posibilidad de que exista un rol adecuado en el proyecto remoto.

**Permisos observados en Supabase** · Ninguno. Para reanudar, el responsable debe confirmar por un canal aprobado la identidad de un rol observador existente, su alcance efectivo de lectura y sus membresías. La revisión de historial requiere visibilidad completa y lectura acotada a `public.migrations` si esa tabla existe.

## 3. Resultados de los nueve bloques SQL

| N.º | Bloque de D4.1 | Resultado |
| ---: | --- | --- |
| 1 | Q1 · Identidad, TLS y objetos | Sin ejecutar por el requisito previo de identidad y privilegios. |
| 2 | Q2 · Columnas, tipos y secuencias | Sin ejecutar. |
| 3 | Q3 · Restricciones, relaciones e índices | Sin ejecutar. |
| 4 | Q4 · Precontrol de la tabla de historial | Sin ejecutar. |
| 5 | Q4 · Lectura y comparación del historial | Sin ejecutar. |
| 6 | Q5 · Roles y membresías | Sin ejecutar. |
| 7 | Q5 · Privilegios efectivos | Sin ejecutar. |
| 8 | Q5 · Privilegios por defecto | Sin ejecutar. |
| 9 | Q6 · RLS, vistas, funciones y exposición | Sin ejecutar. La configuración efectiva de Data API tampoco se consultó en el panel. |

## 4. Comparación y diferencias

La referencia de [D4.1](verificacion-supabase-d4.md) conserva las 26 migraciones y las 38 tablas esperadas, incluido el historial de Laravel. Todos los objetos remotos, su compatibilidad y las posibles colisiones se clasifican provisionalmente como **no verificables con los permisos disponibles**. No hay evidencia remota para clasificar ningún objeto como compatible, pendiente de migración o en conflicto.

## 5. Riesgos de seguridad

- La credencial local identificada no cumple la condición de privilegio mínimo para esta inspección. El bloqueo evitó usarla. Su presencia en la configuración local no acredita por sí sola exposición ni un incidente remoto.
- Los grants efectivos, las membresías, RLS y la exposición de Data API quedan sin verificar. Mantenerlos como condiciones pendientes en la lista previa de [D3](preparacion-produccion-d3.md).

## 6. Estado de las migraciones

**Local** · 26 nombres en la referencia D4.1. **Remoto** · Historial indeterminado, incluida la existencia de `public.migrations`. No se ejecutaron migraciones ni seeders, y no se alteró ningún registro de historial.

## 7. Recomendaciones para preproducción

1. Confirmar proyecto, endpoint aprobado, base y rol observador mediante el responsable de Supabase. Configurar el acceso por un canal seguro y mantener los secretos fuera del chat y del informe.
2. Acreditado el acceso, ejecutar los nueve bloques de D4.1 con transacciones de solo lectura. Reconciliar cada objeto y lote con la referencia, y confirmar la exposición efectiva de Data API mediante una evidencia aprobada.
3. Definir el ensayo de respaldo y restauración en un destino aislado y decidir el lote de migraciones tras revisar los resultados reales. El ensayo requiere su propia autorización.

## 8. Operaciones que requieren autorización adicional

- Crear un rol observador o modificar grants, membresías o credenciales si el responsable confirma que falta un rol adecuado.
- Ampliar el alcance de lectura, consultar el panel con permisos distintos, o transferir un inventario o una exportación.
- Crear respaldos o recursos, restaurar, reconciliar el esquema, aplicar migraciones o seeders, cambiar Data API o RLS y desplegar.

**Cierre** · Solo se creó este documento. No hubo conexiones a Supabase, consultas remotas, lecturas de datos personales, cambios a `backend/.env`, escrituras, commits ni despliegues.

## 9. D4.2-C · Continuación autorizada

**Estado** · Aprovisionamiento detenido en la verificación previa. El propietario autorizó expresamente crear únicamente `navidad_audit_observer` con `NOLOGIN`. La autorización identifica el proyecto `tsomaylcaqawyoyvpnuh`. Sigue pendiente vincular una conexión y una cuenta administradora a ese proyecto mediante evidencia de su configuración oficial.

| Comprobación | Resultado |
| --- | --- |
| Endpoint, puerto y base | La evidencia local previa indica un pooler y la base declarada `postgres`. No se encontró confirmación independiente del hostname, puerto y base efectiva en la configuración oficial. |
| Cuenta administradora | No se pudo confirmar una cuenta designada para esta operación ni un perfil de conexión aprobado. |
| Existencia del rol | Indeterminada. La consulta al catálogo queda pendiente hasta confirmar destino e identidad. |
| Creación y grants | No se ejecutó `CREATE ROLE` ni se concedieron grants o membresías. |
| Privilegios efectivos | Sin observar. Queda pendiente comprobar permisos de `PUBLIC`, membresías, acceso a tablas, columnas, vistas, vistas materializadas, secuencias y funciones, capacidad de escritura o creación y conexión a otras bases. |
| Recomendación | Mantener `LOGIN` fuera del alcance. D4.2-D requiere una decisión separada tras completar D4.2-C. |

**Reversión prevista** · Si se confirma que el rol no existe y se crea uno nuevo conforme a la autorización, registrar su OID y atributos. Antes de revertir, verificar el destino, la identidad del rol creado, su estado `NOLOGIN` y la ausencia de sesiones y dependencias. Con autorización para revertir, ejecutar solo `DROP ROLE navidad_audit_observer;`. Si se detecta una dependencia o la identidad difiere, detenerse. Actualmente no hay cambios remotos que revertir.

**Operaciones realizadas** · Revisión local del informe y búsqueda de un perfil de conexión independiente. No se abrió una conexión a Supabase ni se ejecutó SQL remoto, incluidos los bloques de D4.1. El único archivo actualizado fue este informe.

**Confirmación pendiente** · Solicitar al propietario o responsable evidencia de la configuración oficial del proyecto con hostname, puerto y base, y el nombre de la cuenta PostgreSQL designada para administrar el rol. El acceso se proporciona por un canal seguro, sin contraseñas ni cadenas completas en el informe.

### D4.2-C · Verificación con datos del Dashboard

El propietario confirmó desde el Dashboard el proyecto `tsomaylcaqawyoyvpnuh`, el endpoint de sesión `aws-0-us-east-1.pooler.supabase.com:5432`, la base `postgres` y la cuenta administradora `postgres.tsomaylcaqawyoyvpnuh`. Los cuatro parámetros coinciden con la configuración local; su credencial se preparó únicamente para el proceso de conexión y no se mostró.

La primera prueba encontró una restricción local de red. El intento autorizado fuera del sandbox alcanzó el endpoint confirmado, pero `psql` rechazó el certificado con `sslmode=verify-full` y las CA del sistema. No se disponía de la CA de PostgreSQL de Supabase indicada por el Dashboard. Se mantuvo la validación estricta y el intento terminó antes de autenticar la sesión o ejecutar SQL. [Validación TLS en Supabase](https://supabase.com/docs/guides/platform/ssl-enforcement)

**Resultado** · No se confirmaron `session_user`, `current_user` ni `current_database()` en el servidor. La existencia de `navidad_audit_observer` y los privilegios efectivos siguen indeterminados. No se creó ni modificó ningún rol, no se asignaron membresías y no se ejecutaron grants, cambios de permisos, migraciones, seeders ni los bloques D4.1. Se conservó `backend/.env`.

**Reversión y continuación** · No hay cambios remotos que revertir. Sigue vigente el procedimiento de reversión previsto arriba para un rol nuevo. Obtener la CA desde **Database Settings → SSL Configuration** del proyecto y usarla únicamente en el cliente de esta sesión. Solo después de verificar TLS, identidad y ausencia del rol podrá ejecutarse la creación autorizada. D4.2-D permanece pendiente.

### D4.2-C · Resultado con CA verificada

**Identidad** · Proyecto `tsomaylcaqawyoyvpnuh` según el Dashboard y el encaminamiento de Supavisor con la cuenta `postgres.tsomaylcaqawyoyvpnuh`. Se usó exclusivamente `aws-0-us-east-1.pooler.supabase.com:5432` en modo sesión. La CA proporcionada se localizó como `prod-ca-2021.crt` en Descargas. Se comprobó que fuera un PEM vigente con atributo de CA y que `psql` aceptara la cadena y el hostname con `sslmode=verify-full`. PostgreSQL devolvió `postgres` para `session_user`, `current_user` y `current_database()`. La cuenta tenía capacidad de crear roles.

**Creación** · El catálogo confirmó que `navidad_audit_observer` no existía. La transacción repitió la comprobación de identidad y ausencia, ejecutó exclusivamente el `CREATE ROLE` autorizado y confirmó el cambio. Rol creado con OID `17752`, `NOLOGIN`, `NOSUPERUSER`, `NOCREATEDB`, `NOCREATEROLE`, `NOINHERIT`, `NOREPLICATION`, `NOBYPASSRLS`, un máximo de una conexión y `PASSWORD NULL`. La única membresía observada fue la administración automática del rol nuevo por su creador `postgres` con `ADMIN=true`, `INHERIT=false` y `SET=false`. El observador no quedó como miembro de ningún rol. No se ejecutó ningún `GRANT` ni `REVOKE`. [Comportamiento de CREATEROLE](https://www.postgresql.org/docs/17/role-attributes.html)

| Comprobación de privilegios | Resultado efectivo de catálogo |
| --- | --- |
| Bases | `PUBLIC` concede `CONNECT` y `TEMPORARY` en `postgres`. También concede `CONNECT` en `template1` y `template0`. `template1` permite conexiones en el catálogo; `template0` las deshabilita. No se probaron conexiones a esas bases. No se observó `CREATE` en ninguna base. |
| Esquemas | `USAGE` en `public`, `pg_catalog` e `information_schema`. Sin propiedad de esquemas ni privilegio `CREATE`. Los esquemas administrados observados, entre ellos `auth`, `storage` y `vault`, no eran utilizables por el rol. |
| Relaciones | En los esquemas operativos utilizables, el catálogo devolvió nueve tablas ordinarias de `public`. Cero con lectura de tabla o columna o privilegios de modificación detectados. No aparecieron vistas ni vistas materializadas operativas alcanzables. Los catálogos y las vistas del sistema se excluyeron de este recuento. |
| Secuencias | Cuatro en el esquema utilizable `public`. Cero con `USAGE`, `SELECT` o `UPDATE` efectivos. |
| Rutinas | 3.258 firmas ejecutables en `pg_catalog` y 11 en `information_schema`. Ninguna de estas figuraba con `SECURITY DEFINER`. No se detectaron rutinas ejecutables en otros esquemas. El recuento de privilegios no prueba el comportamiento de cada rutina. |

**Riesgos y recomendación** · Mantener `NOLOGIN`. `TEMPORARY` en `postgres` y el permiso de catálogo `CONNECT` sobre `template1` exceden el alcance acordado. D4.2-D debe decidir cómo limitar ese alcance o utilizar un extracto o ejecutor restringido. El estado de tablas, constraints, historial y Data API sigue fuera de esta etapa.

**Operaciones y reversión** · La única escritura remota fue crear el rol. El inventario posterior usó una transacción de solo lectura y consultó metadatos, sin leer datos personales. No se ejecutaron los nueve bloques D4.1, migraciones, seeders ni cambios a `PUBLIC`. `backend/.env` quedó intacto. Para revertir con autorización, reconfirmar destino, OID `17752`, estado `NOLOGIN` y ausencia de sesiones y dependencias de objetos. Ejecutar exclusivamente `DROP ROLE navidad_audit_observer;` y verificar su ausencia. Si hay discrepancias o dependencias, detenerse. No se realizó la reversión.

## 10. D4.2-D · Alternativa mediante extractos sanitizados

**Estado** · Procedimiento preparado, pendiente de autorización de ejecución. El administrador de Supabase obtiene los resultados y los revisa antes de entregarlos. La comparación se realiza localmente con esos archivos. El rol `navidad_audit_observer` permanece con `NOLOGIN`; los permisos compartidos de `PUBLIC` quedan fuera de esta operación.

### Ejecución y exportación propuestas

1. Tras la autorización expresa, el responsable confirma el proyecto `tsomaylcaqawyoyvpnuh`, el endpoint oficial, la base y el alcance de los objetos que pueden compartirse. Inicia una sesión con TLS `verify-full` y la CA aprobada. Usa el encabezado de Q1, comprueba las identidades y `transaction_read_only=on` y mantiene los límites de tiempo de D4.1. Ante discrepancia o error, cierra la transacción con `ROLLBACK` y registra los bloques pendientes. [Bloques D4.1](verificacion-supabase-d4.md)
2. Ejecuta únicamente los nueve bloques documentados y autorizados, en orden y sin cambiar de rol. Para los bloques de historial, aplica primero el precontrol. El bloque 5 solo puede leer `id`, `migration` y `batch` de `public.migrations` cuando el bloque 4 confirma forma, acceso y visibilidad completa según D4.1. Si falta la tabla, registra su ausencia. Si la visibilidad o la forma son inciertas, registra el historial como no verificable. Termina con `ROLLBACK`.
3. Captura únicamente las cuadrículas de resultados aprobadas, en CSV UTF-8 o JSON estructurado. Para bloques con varios resultados, usa archivos separados, por ejemplo `Q2-columnas.csv` y `Q2-secuencias.csv`. Conserva encabezados, nulos, booleanos y ordinales explícitos. Registra por resultado el bloque, fecha UTC, versión de PostgreSQL, alcance, estado y si la exportación está completa, filtrada, omitida o falló. Distingue un resultado completo sin filas de una exportación parcial. Evita volcados generales, capturas de páginas completas y transcripciones que incluyan parámetros de conexión.
4. Antes de compartir, revisa los valores además de los encabezados. Retira datos personales, contraseñas, claves, tokens, cadenas completas, IP interna de servidor y cualquier literal sensible dentro de defaults, expresiones, índices, políticas o entradas desconocidas del historial. No exportes cuerpos de funciones, resultados de consultas sobre datos de aplicación ni valores actuales de secuencias. Conserva los identificadores de objetos de Laravel cuando estén aprobados. Si los nombres de otros objetos o cuentas son sensibles, usa alias estables y mantén su correspondencia bajo control del responsable. Conserva las identidades de rol necesarias para interpretar las ACL, como `PUBLIC`, `anon` y `authenticated`.
5. Marca de forma explícita cada campo omitido o redactado. Si una definición necesita redacción, el responsable puede compararla en el entorno autorizado con la definición local y devolver un resultado firmado o identificado por bloque y objeto, con una explicación sanitizada. La redacción no cuenta como coincidencia automática. Comparte únicamente el paquete sanitizado por el canal acordado y aplica la política de retención a cualquier salida original.

### Selección por bloque

Los nueve bloques pueden ser evaluados por un administrador autorizado. El bloque 5 depende del precontrol y ciertas salidas de Q6 también requieren evidencia del panel.

| Bloque | Extracto permitido | Comparación o condición |
| --- | --- | --- |
| 1 · Q1 | Confirmación de identidad y TLS, versión, inventario de esquemas y objetos, clase, propiedad y flags RLS. | Comparar los 38 nombres y clases esperados, incluido `public.migrations`, sin deducir diferencias del recuento de D4.2-C. Reportar homónimos y objetos adicionales por separado. |
| 2 · Q2 | Columnas, tipos, nulabilidad, posición, identidad, generación, defaults y colación sanitizados. Definición y dependencia de secuencias. | Comparar columnas y configuración de claves. Una expresión omitida deja incompleta la verificación de ese campo. |
| 3 · Q3 | Restricciones, referencias, acciones, validación, definiciones e indicadores de índices y predicados. | Comparar PK, FK, CHECK, UNIQUE y definición de índices, incluidas condiciones parciales y validez. |
| 4 · Q4 precontrol | Clase del objeto, herencia, flags RLS, atributos y acceso sobre las tres columnas del historial. | Determinar si puede ejecutarse el bloque 5. Si el resultado está vacío, usar Q1 para distinguir ausencia de un homónimo incompatible. |
| 5 · Q4 historial | Nombre del archivo, orden local, ID registrado, lote, copias y estado. Sanitizar entradas ajenas al inventario si contienen información sensible. | Reconciliar los 26 nombres, duplicados, ausencias, entradas ajenas y orden de aplicación. Contrastar con Q1–Q3 antes de declarar una migración equivalente. |
| 6 · Q5 roles | Atributos, propiedad según inventario y membresías efectivas. Alias consistentes para roles privados. | Comprobar separación entre ejecución y migración, herencia y capacidad de asumir roles. |
| 7 · Q5 ACL efectivas | Permisos de tabla, columna y secuencia por rol y objeto. | Contrastar alcance de Laravel y de las identidades API. Indicar el resultado como indeterminado si alguno de los roles esperados no pudo identificarse. |
| 8 · Q5 ACL por defecto | Creador, alcance, tipo de objeto, beneficiario y privilegio. | Revisar exposición futura por creador y esquema. Cruzar con los permisos sobre objetos existentes. |
| 9 · Q6 | RLS declarada, dependencias de vistas, firmas de rutinas y permisos de ejecución, pistas de PostgREST y publicaciones observadas. | Revisar rutas indirectas y políticas. Las pistas SQL son parciales para determinar exposición efectiva. |

### Comparación local reproducible

1. Usar el anexo de D4.1 como referencia y los 26 archivos locales para resolver dudas de definición. Si se automatiza, comparar archivos estructurados con claves `esquema/tabla`, `esquema/tabla/columna`, `esquema/tabla/restricción`, `esquema/tabla/índice`, `esquema/secuencia`, `migración` y `rol/objeto/privilegio`. Completar `public` únicamente cuando el bloque ya lo fije. Ordenar registros por esas claves y detectar duplicados antes de cotejar.
2. Comparar tipos PostgreSQL, nulabilidad, defaults, orden de columnas en claves, destino y acciones de FK, validación, unicidad y predicados. Normalizar únicamente representaciones equivalentes y documentar cómo. Preservar literales, expresiones, orden dentro de claves y predicados. Hacer revisión manual cuando dos definiciones difieran en texto pero puedan ser equivalentes.
3. Para migraciones, ordenar las entradas remotas por `recorded_id` y cotejar nombres contra los 26 archivos en su orden local. Revisar huecos y lotes. Una entrada en el historial no demuestra que las columnas o restricciones sigan presentes. Una tabla existente con historial ausente tampoco autoriza marcarla como aplicada.
4. Usar un registro con columnas `objeto | esperado | observado | evidencia | clasificación | acción propuesta`. Clasificar como **compatible** cuando la evidencia completa muestra equivalencia; **pendiente de migración** cuando historial y catálogo respaldan que la migración falta y no hay colisión; **conflicto** ante un homónimo, deriva o historial contradictorio; **riesgo de seguridad** ante exposición o privilegios fuera del alcance; y **no verificable** cuando falte información o haya redacción sin validación suficiente. Si un objeto tiene una diferencia estructural y otra de seguridad, registrar ambas. El resultado se revisa antes de recomendar cualquier operación remota.

### Evidencia que requiere el panel

Solicitar al responsable un extracto fechado del proyecto con el interruptor de Data API, la lista efectiva de esquemas expuestos y el ajuste de exposición automática de nuevas tablas, cuando esté disponible. Para Realtime, contrastar los ajustes efectivos del proyecto y los objetos habilitados con las publicaciones del bloque 9 si el servicio se usa. Limitar la evidencia a esos campos y al identificador del proyecto. Excluir claves, URLs con credenciales y cualquier información de otros proyectos. `pgrst.db_schemas` ausente o presente en SQL no prueba el estado efectivo del servicio. Tampoco se infiere por los extractos el comportamiento de una función o el acceso real desde una sesión de cliente API. [Seguridad de Data API en Supabase](https://supabase.com/docs/guides/api/securing-your-api)

### Cierre del rol observador

- **Conservación deshabilitada.** El último estado verificado es `NOLOGIN` y sin contraseña. Mientras siga vigente, conservarlo así no requiere ejecutar cambios. Si una comprobación posterior encuentra un estado diferente al esperado, detenerse y solicitar aprobación para corregirlo.
- **Eliminación cuando ya no haga falta.** Requiere autorización expresa aparte. El responsable reconfirma proyecto, base, nombre, OID `17752`, `NOLOGIN` y ausencia de sesiones, propiedad, grants o dependencias inesperadas. Documentar la membresía administrativa automática de `postgres` ya observada y comprobar que se mantiene en el estado previsto. Si todo coincide, ejecutar solo `DROP ROLE navidad_audit_observer;` y verificar la ausencia del rol. Si el rol cambió o hay dependencias, detenerse. El procedimiento excluye `DROP OWNED`, cambios a `PUBLIC` y revocaciones globales.

**Cierre de D4.2-D** · Se prepararon las instrucciones y la comparación manual. No se obtuvieron extractos remotos, no se ejecutó SQL adicional y no se modificó el rol. Para continuar se requiere autorización expresa para que el administrador ejecute los nueve bloques en solo lectura y comparta los extractos sanitizados. La eliminación del rol es una decisión independiente.

## 11. D4.2-D · Ejecución de la auditoría autorizada

**Fecha** · 23 de noviembre de 2026  
**Resultado** · Los nueve bloques de D4.1 se ejecutaron sin errores. El proyecto contiene la base inicial de Laravel. Hay **9 de 38 tablas esperadas** y **3 de 26 migraciones registradas**. La auditoría identificó **29 tablas ausentes y 23 migraciones pendientes**. La recomendación de preproducción queda condicionada a revisar la exposición futura y confirmar la identidad de ejecución de Laravel.

### Identidad y seguridad de conexión

- Proyecto `tsomaylcaqawyoyvpnuh` según el endpoint y la cuenta del pooler confirmados por el propietario. Se usó exclusivamente `aws-0-us-east-1.pooler.supabase.com:5432` en modo sesión, con `sslmode=verify-full` y la CA pública aprobada `prod-ca-2021.crt`. La autenticación y la validación TLS del cliente al pooler pasaron. No se registraron credenciales ni la cadena de conexión completa.
- Q1 devolvió `postgres` como `session_user`, `current_user` y base. El servidor informó PostgreSQL **17.12** y `transaction_read_only=on`. Se comprobó la identidad antes de inventariar objetos. Se conservaron los límites documentados de 10 segundos por sentencia, 2 segundos para espera de bloqueo y 30 segundos de inactividad dentro de la transacción. El último bloque cerró con `ROLLBACK`.
- `pg_stat_ssl` devolvió `false` para el backend observado por PostgreSQL. Este resultado corresponde al tramo **pooler → PostgreSQL**, mientras que `verify-full` protegió **cliente → pooler**. Queda pendiente confirmar con el responsable o el proveedor la garantía de transporte del tramo interno para producción. [Conexiones a Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres) · [Validación TLS](https://supabase.com/docs/guides/platform/ssl-enforcement)

### Extracto sanitizado por bloque

| N.º | Resultado |
| ---: | --- |
| 1 · Q1 | 14 objetos en el alcance. Nueve tablas y cuatro secuencias de `public`, más `auth.users` como metadato. No apareció `supabase_migrations.schema_migrations` en el filtro. |
| 2 · Q2 | 50 columnas y cuatro secuencias. Las 50 columnas existentes coinciden por nombre, tipo y nulabilidad con la referencia local. Se omitieron 26 valores de colación al sanear la salida, por lo que la colación queda sin verificar. |
| 3 · Q3 | 11 restricciones validadas, nueve PK y dos UNIQUE, y 16 índices B-tree válidos, listos y activos. No se observaron FK, CHECK ni índices parciales en las nueve tablas actuales. Las 11 restricciones y los cinco índices adicionales presentes coincidieron con las definiciones locales. |
| 4 · Q4 precontrol | `public.migrations` es una tabla ordinaria sin hijos por herencia ni RLS. `id`, `migration` y `batch` coinciden en tipo y nulabilidad y eran legibles por la cuenta autorizada. Pasó el precontrol. |
| 5 · Q4 historial | 26 resultados de la comparación con la referencia. Tres registros reales del lote 1. Los otros 23 aparecen sin registrar. No se observaron duplicados ni nombres ajenos. |
| 6 · Q5 roles | Cinco roles identificados y 17 relaciones de membresía observadas en el alcance. `authenticator` puede asumir `anon`, `authenticated` y `service_role` sin heredar sus privilegios directamente. `postgres` es propietario de las nueve tablas y tiene `BYPASSRLS`, `CREATEDB` y `CREATEROLE`. |
| 7 · Q5 ACL efectivas | 52 combinaciones de cuatro roles de la superficie API por 13 objetos públicos. No se observaron privilegios efectivos de tabla, columna o secuencia para `anon`, `authenticated`, `service_role` o `authenticator` en esos objetos. |
| 8 · Q5 ACL por defecto | 60 entradas. En `public` se observó al menos un creador cuyos defaults conceden a `anon`, `authenticated` y `service_role` permisos de tabla como `SELECT` e `INSERT`, permisos de secuencia y `EXECUTE` para rutinas futuras. Estos defaults y su creador deben revisarse antes de migrar. |
| 9 · Q6 | Las nueve tablas de `public` tienen RLS y FORCE RLS deshabilitadas y no mostraron políticas. No se observaron dependencias de vistas ni rutinas en los filtros de Q6, configuración SQL visible de `pgrst.db_schemas` ni tablas de `public` en publicaciones. La exposición efectiva del proyecto sigue pendiente del panel. |

Las cifras describen el alcance de las consultas, no un inventario general de esquemas administrados. Se omitió la IP interna y se usaron alias para identidades operativas privadas cuando correspondía. El historial fue la única tabla de aplicación leída. La comparación de metadatos no incluyó filas de usuarios, sesiones, niños, apoderados u otras tablas operativas.

### Esquema e historial comparados

Las tablas presentes son `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions` y `users`. El catálogo distinguió `auth.users` de `public.users`. No se observaron tablas adicionales ni colisiones de clase en `public` en el alcance de Q1.

| Tabla presente | Columnas y tipos observados, `?` indica nulabilidad |
| --- | --- |
| `cache` | `key character varying(255)`, `value text`, `expiration bigint` |
| `cache_locks` | `key character varying(255)`, `owner character varying(255)`, `expiration bigint` |
| `failed_jobs` | `id bigint`, `uuid character varying(255)`, `connection text`, `queue text`, `payload text`, `exception text`, `failed_at timestamp(0) without time zone` |
| `job_batches` | `id character varying(255)`, `name character varying(255)`, `total_jobs integer`, `pending_jobs integer`, `failed_jobs integer`, `failed_job_ids text`, `options text?`, `cancelled_at integer?`, `created_at integer`, `finished_at integer?` |
| `jobs` | `id bigint`, `queue character varying(255)`, `payload text`, `attempts smallint`, `reserved_at integer?`, `available_at integer`, `created_at integer` |
| `migrations` | `id integer`, `migration character varying(255)`, `batch integer` |
| `password_reset_tokens` | `email character varying(255)`, `token character varying(255)`, `created_at timestamp(0) without time zone?` |
| `sessions` | `id character varying(255)`, `user_id bigint?`, `ip_address character varying(45)?`, `user_agent text?`, `payload text`, `last_activity integer` |
| `users` | `id bigint`, `name character varying(255)`, `email character varying(255)`, `email_verified_at timestamp(0) without time zone?`, `password character varying(255)`, `remember_token character varying(100)?`, `created_at timestamp(0) without time zone?`, `updated_at timestamp(0) without time zone?` |

Los cuatro defaults de ID usan las secuencias de `failed_jobs`, `jobs`, `migrations` y `users`, vinculadas a su columna `id`. El otro default observado es `CURRENT_TIMESTAMP` en `failed_jobs.failed_at`. Los índices adicionales presentes son `cache_expiration_index`, `cache_locks_expiration_index`, `jobs_queue_index`, `sessions_last_activity_index` y `sessions_user_id_index`. Los otros 11 índices respaldan las nueve PK y dos UNIQUE. `users.is_active` y `users_is_active_index` faltan conforme a la migración pendiente que los agrega.

| ID | Lote | Migración registrada |
| ---: | ---: | --- |
| 1 | 1 | `0001_01_01_000000_create_users_table` |
| 2 | 1 | `0001_01_01_000001_create_cache_table` |
| 3 | 1 | `0001_01_01_000002_create_jobs_table` |

### Clasificación y acciones de preproducción

| Clasificación | Hallazgo y acción |
| --- | --- |
| **Compatible** | La estructura observada de la base inicial coincide en columnas, tipos, nulabilidad, restricciones e índices de esa etapa. Q4 respalda el orden de los tres archivos iniciales. La colación se mantiene como verificación aparte. |
| **Pendiente de migración** | Quedan los 23 archivos posteriores al lote inicial. Faltan 29 tablas de auditoría, permisos, campañas, territorio, personas, inventario, compras y entregas, además de `users.is_active` y su índice. El inventario completo de objetos esperados está en D4.1. No se observó una colisión por nombre para esas tablas. |
| **Conflicto** | No se identificó un conflicto estructural entre los objetos comparables del extracto. No se evaluaron conflictos de datos ni consumidores externos. |
| **Riesgo de seguridad** | RLS está deshabilitada en las nueve tablas actuales y existen ACL por defecto amplias para roles API. Q5.7 mostró ausencia de acceso efectivo sobre los objetos actuales para los cuatro roles inspeccionados, pero ese resultado no cubre objetos futuros. Confirmar qué rol creará las tablas y revisar sus defaults, grants y exposición antes del ensayo. |
| **Riesgo de seguridad** | El transporte del pooler al servidor no apareció cifrado en el backend observado. Solicitar evidencia de la garantía de ese tramo antes de aprobar la topología de producción. |
| **No verificable** | Colaciones omitidas, roles separados de ejecución y migración, configuración efectiva de Data API y Realtime y comportamiento de acceso desde identidades API. La cuenta administrativa identificada para esta auditoría no acredita la identidad del runtime. |

Para preproducción, solicitar evidencia fechada del Dashboard sobre Data API, lista efectiva de esquemas y exposición automática de nuevas tablas. Confirmar el uso y configuración de Realtime. La ausencia de resultados en Q6 para PostgREST y publicaciones de `public` no prueba que esos servicios estén deshabilitados. Identificar por separado el rol de Laravel y el migrador, revisar sus privilegios efectivos y resolver los riesgos antes de ensayar los 23 archivos pendientes en un destino aislado. El ensayo deberá incluir una restauración comprobada y una validación de grants y RLS. [Seguridad de Data API](https://supabase.com/docs/guides/api/securing-your-api) · [Plan D3](preparacion-produccion-d3.md)

**Cierre** · La auditoría se limitó a los nueve bloques autorizados, en solo lectura. No se hicieron escrituras, DDL, migraciones, seeders, cambios de privilegios ni de configuración. El observador se mantuvo según su último estado verificado, `NOLOGIN`, sin cambios ni eliminación. `backend/.env` quedó intacto. Cualquier paso de preproducción, cambio remoto o eliminación del rol requiere una nueva autorización.
