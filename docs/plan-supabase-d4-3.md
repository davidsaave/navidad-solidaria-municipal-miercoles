# D4.3 — Plan de actualización segura de Supabase

**Fecha** · 23 de noviembre de 2026  
**Estado** · Plan preparado para aprobación. En D4.3 solo se revisaron archivos locales y documentación pública.

El destino auditado en [D4.2-D](resultado-supabase-d4-2.md) es el proyecto `tsomaylcaqawyoyvpnuh`, con PostgreSQL 17.12, 9 de las 38 tablas esperadas y las tres migraciones base de Laravel registradas en el lote 1. Quedan 23 migraciones y 29 tablas por crear. En el alcance comparado no se observaron colisiones estructurales. Siguen pendientes la exposición efectiva de Data API y Realtime, los permisos por defecto aplicables al creador de las tablas y la garantía del tramo pooler → PostgreSQL. El proyecto no está listo para el corte hasta resolver esos puntos y ensayar la recuperación.

## 1. Inventario y secuencia

Aplicar en el orden de los nombres de archivo de [las migraciones locales](../backend/database/migrations). Los tres archivos `0001_01_01_000000–000002` ya constan en el historial. Verificar su estado al inicio de la ventana. La tabla indica dependencias principales además de `users` cuando intervienen responsables de operaciones. Las definiciones detalladas están en el [inventario D4.1](verificacion-supabase-d4.md).

| N.º | Archivo pendiente | Cambio al aplicar y dependencias principales |
| ---: | --- | --- |
| 1 | `2026_11_19_000001_add_is_active_to_users_table` | Altera `users` existente. Añade `is_active` booleano con valor inicial y default `true` e índice. Revisar antes el significado de activar por defecto las cuentas existentes. |
| 2 | `2026_11_19_000002_create_activity_logs_table` | Crea `activity_logs`. FK opcional a `users` e índices por actor, evento/fecha y objeto. |
| 3 | `2026_11_19_044007_create_permission_tables` | Crea `permissions`, `roles`, `model_has_permissions`, `model_has_roles` y `role_has_permissions`. PK/FK, índices y unicidad por nombre y guard. Depende de la configuración Spatie y toca su caché de permisos. |
| 4 | `2026_11_19_050001_create_campaigns_table` | Crea `campaigns` con año único, estado, fechas y FK a `users`. |
| 5 | `2026_11_19_050002_create_sectors_and_delivery_points_tables` | Crea `sectors` y `delivery_points` con FK punto–sector, unicidades e índices operativos. |
| 6 | `2026_11_19_050003_create_guardians_and_children_tables` | Crea `guardians` y `children`. HMAC de RUT, unicidad parcial en menores con RUT, autorreferencia de duplicados y FK a revisores/creadores. |
| 7 | `2026_11_19_050004_create_child_guardians_table` | Crea `child_guardians` y su historial. FK a niños y apoderados. Índices únicos parciales del vínculo vigente y apoderado principal. |
| 8 | `2026_11_19_050005_create_campaign_registrations_tables` | Crea `campaign_code_counters` y `campaign_registrations`. Depende de campañas, niños y puntos. Unicidades por código, niño por campaña y secuencia por campaña. |
| 9 | `2026_11_19_050006_create_toy_categories_and_toys_tables` | Crea `toy_categories` y `toys`. Árbol de categorías, unicidad parcial en la raíz, SKU e índices de catálogo. |
| 10 | `2026_11_19_050007_create_inventory_balances_table` | Crea `inventory_balances`. FK a juguetes y puntos, saldo único por combinación e índices compuestos. |
| 11 | `2026_11_19_050008_create_suppliers_and_purchases_tables` | Crea `suppliers` y `purchases`, con HMAC, FK a proveedor/campaña y sus índices. |
| 12 | `2026_11_19_050009_create_purchase_items_table` | Crea `purchase_items`. FK a compra y juguete, cantidades, importes y claves compuestas para recepción. |
| 13 | `2026_11_19_050010_create_purchase_receipts_tables` | Crea `purchase_receipts` y `purchase_receipt_items`. Depende de compras, líneas y puntos. Las FK compuestas vinculan líneas y recepciones a la misma compra. |
| 14 | `2026_11_19_050011_create_toy_assignments_table` | Crea `toy_assignments`. FK compuestas a inscripción y saldo del mismo punto e índice único parcial de asignación activa. |
| 15 | `2026_11_19_050012_create_delivery_authorizations_table` | Crea `delivery_authorizations`. Depende de inscripciones, apoderados y usuarios. HMAC único y CHECK de modalidad y datos vinculados. |
| 16 | `2026_11_19_050013_create_deliveries_tables` | Crea `deliveries` y `delivery_items`. Depende de inscripciones, vínculos, autorizaciones y asignaciones. FK compuestas, entrega activa única y CHECK de receptor/anulación. |
| 17 | `2026_11_19_050014_create_inventory_movements_table` | Crea `inventory_movements`. Depende de saldos, recepciones, asignaciones y entregas. CHECK del origen, cantidades y relaciones de reversión. |
| 18 | `2026_11_19_050015_create_delivery_receipts_and_evidence_tables` | Crea `delivery_receipts` y `delivery_evidence`, con FK a entregas, unicidad de comprobante, índices y CHECK de metadatos. El DDL crea referencias y metadatos, sin copiar archivos. |
| 19 | `2026_11_19_050016_add_business_integrity_constraints` | Agrega 21 CHECK sobre tablas recién creadas. Incluye fechas, cantidades, saldos, IVA, intentos y estados. |
| 20 | `2026_11_20_000001_add_c1_campaign_and_child_details` | Altera `campaigns` y `children`. Agrega descripción, sexo, dirección, sector y observaciones. FK e índice de sector. |
| 21 | `2026_11_22_000001_add_inventory_catalog_fields` | Altera `toys` e `inventory_balances`. Agrega sexo recomendado, costo, ruta de foto y mínimo, con CHECK de costo y mínimo. |
| 22 | `2026_11_22_000002_support_exact_gross_purchase_prices` | Agrega `purchase_items.price_basis` con default `net`. Reemplaza `purchase_item_vat_check` creado en el paso 19 para admitir precio neto y bruto exacto. |
| 23 | `2026_11_22_000003_allow_unsigned_delivery_receipts` | Altera `delivery_receipts`. Relaja tres `NOT NULL` de firma y agrega CHECK para exigir los tres metadatos juntos o ninguno. |

Tres migraciones previas más estas 23 deben producir **26 entradas esperadas**. Las nueve tablas observadas más las 29 nuevas deben producir **38 tablas de la aplicación**, incluido `public.migrations`. Comparar definiciones e historial además de los recuentos.

## 2. Riesgos y criterios de parada

| Riesgo | Control y condición para detenerse |
| --- | --- |
| Estado de cuentas existentes | El primer cambio añade `is_active=true` también para filas existentes. Confirmar la política de activación e impacto con el responsable mediante una verificación agregada autorizada. Si la política exige otro tratamiento, aprobar una reconciliación antes de ejecutar. |
| Bloqueo sobre tablas existentes | `ALTER TABLE` puede requerir un bloqueo fuerte. Crear índices sin modo concurrente puede bloquear escrituras y validar CHECK/FK puede recorrer tablas. Medir en el ensayo con volumen representativo. Pausar escritores y fijar límites de espera y ejecución acordados. Ante timeout, bloqueo inesperado o impacto operativo, detener el lote y revisar estado. [PostgreSQL 17, ALTER TABLE](https://www.postgresql.org/docs/17/sql-altertable.html) |
| Validación de datos | Las tablas nuevas empiezan vacías si el historial y esquema permanecen como en D4.2-D. Si el precontrol descubre objetos, datos inesperados, constraints duplicados, referencias rotas o historial divergente, detenerse. Evitar resolverlo borrando datos o marcando migraciones manualmente. |
| Ejecución parcial | Un fallo puede dejar migraciones anteriores confirmadas. Conservar evidencias de la última migración registrada y comparar catálogo e historial antes de decidir una corrección o reintento. |
| Rollback destructivo | Los `down()` de creación eliminan tablas y sus datos. Otros eliminan columnas, rutas o metadatos. El rollback de IVA puede rechazar importes brutos registrados y el de firma falla con comprobantes sin firma. Una reversión de código solo es aceptable si la versión anterior funciona con el esquema y datos resultantes. |
| Accesos, RLS y transporte | Detenerse si no se puede comprobar identidad, TLS, exposición efectiva, creador de objetos o privilegios efectivos. `verify-full` solo acreditó el cliente → pooler en D4.2-D; PostgreSQL reportó `ssl=false` en el tramo observado desde el servidor. Obtener una garantía documentada para ese tramo o aprobar otro endpoint y ensayarlo. |
| Respaldo o recuperación incompletos | Sin un respaldo verificado, copia privada compatible y restauración ensayada dentro de los objetivos aprobados, no abrir la ventana de escritura. |

## 3. Respaldo previo y restauración de prueba

1. **Aprobar alcance y objetivos.** Definir punto objetivo de recuperación (RPO), tiempo objetivo (RTO), retención, destino y custodios. Verificar que las funciones de respaldo y PITR del plan contratado cubran esos objetivos. Preparar una copia lógica cifrada si corresponde, con roles, propietarios y ACL documentados por separado. [Respaldos de Supabase](https://supabase.com/docs/guides/platform/backups)
2. **Coordinar el punto de corte.** Pausar los escritores autorizados o usar un mecanismo de versiones ensayado que permita emparejar BD y archivos. Registrar fecha UTC, identificador del punto de restauración, versión de aplicación, historial de migraciones y huella del archivo. Usar un rol de respaldo autorizado y con visibilidad completa. Verificar el código de salida, la integridad SHA-256, legibilidad del catálogo del archivo cuando proceda y la posibilidad de recuperarlo desde su custodio. [PostgreSQL 17, pg_dump](https://www.postgresql.org/docs/17/app-pgdump.html)
3. **Proteger las evidencias privadas.** Respaldar de forma coordinada el volumen `storage/app/private`, con inventario de rutas y sumas para firmas, fotografías de entrega y catálogo. Si aún no existen evidencias, documentar esa condición y ensayar con datos sintéticos. Conservar en el gestor acceso a las versiones necesarias de claves de cifrado y HMAC. El respaldo de PostgreSQL cubre los metadatos y referencias, mientras que el volumen requiere su propia copia.
4. **Restaurar en destino aislado.** Verificar identidad y vacío del destino antes de restaurar. Restringir red y correo. Usar una copia sintética o sanitizada salvo autorización separada para tratar datos reales. Restaurar base y volumen del mismo punto y verificar manifiestos, historial, secuencias, saldos, integridad referencial, descifrado y HMAC, y que cada archivo requerido exista y tenga la suma esperada. Validar acceso y denegación por rol. Definir el tratamiento de sesiones y tokens recuperados antes de una reapertura.
5. **Medir y registrar.** La evidencia debe incluir cobertura de objetos y archivos, pérdidas observadas, RPO/RTO medidos y resultado de recuperación. Un archivo de respaldo legible es insuficiente por sí solo. La aceptación requiere restauración y flujos críticos comprobados.

## 4. Roles, permisos y exposición

| Identidad | Acceso propuesto |
| --- | --- |
| Propietario/migrador dedicado | Solo durante la ventana. Propiedad o facultades acotadas sobre los objetos de aplicación que deban cambiar, acceso al historial y secuencias que use Laravel al migrar, y creación en el esquema aprobado. Verificar capacidad sobre `users` ya existente y FKs a sus claves. Cualquier transferencia de propiedad necesita su propia decisión. Revisar cómo `044007` limpia la caché de Spatie y usar un almacén acotado al proceso si el ensayo lo admite. |
| Runtime Laravel | `CONNECT`, `USAGE` de esquema y DML por tabla según operaciones comprobadas. Conceder `USAGE` solo para secuencias que usen sus inserciones y lectura adicional cuando el flujo la requiera. Limitar auditoría a inserción y lecturas autorizadas, incluida la lectura necesaria para devolver IDs. Sin propiedad, DDL, `BYPASSRLS` ni acceso de escritura al historial. |
| Roles Data API | Sin acceso a objetos de Laravel por defecto. Confirmar permisos sobre tablas, columnas, secuencias, vistas y rutinas, tanto actuales como futuros. |
| Observador D4.2-C | Mantener `NOLOGIN`. La auditoría de preparación usa extractos. |

- **Defaults del creador.** Antes de crear tablas, identificar qué rol ejecutará efectivamente cada DDL y qué privilegios globales y por esquema recibe al crear tablas, secuencias y funciones. Aprobar ACL explícitas o defaults acotados a ese rol y alcance. En PostgreSQL los defaults aplicables al crear se determinan por el rol efectivo. Un ajuste por esquema no elimina por sí solo un permiso global. Usar un objeto sintético de prueba en el entorno aislado para demostrar que los roles API no adquieren permisos. Evitar grants amplios y cambios globales a `PUBLIC`. [Privilegios por defecto de PostgreSQL](https://www.postgresql.org/docs/17/sql-alterdefaultprivileges.html)
- **Data API.** En un proyecto dedicado, proponer deshabilitarla porque React consume Laravel. Si el proyecto es compartido, confirmar dependencias y aprobar una forma de excluir los objetos de aplicación. Las migraciones y la configuración actual apuntan a `public`, por lo que moverlas a otro esquema requeriría revisión de compatibilidad y autorización. Hasta que el equipo verifique el aislamiento, evitar crear objetos potencialmente expuestos con defaults amplios. [Seguridad de Data API](https://supabase.com/docs/guides/api/securing-your-api)
- **RLS.** Las nueve tablas observadas carecen de RLS. Los 23 archivos pendientes no establecen la política de producción. En tablas expuestas, exigir políticas explícitas y comprobar denegaciones con identidades de prueba. Si se activa RLS para la aplicación, diseñar políticas compatibles con su rol SQL y probar CRUD, transacciones y sus FK. Sanctum y Spatie gestionan autorización en Laravel y no transmiten automáticamente identidad de Supabase Auth. No usar `BYPASSRLS` en runtime para remediar fallos de política. [RLS en Supabase](https://supabase.com/docs/guides/database/postgres/row-level-security)
- **Realtime y rutas indirectas.** Confirmar los ajustes reales del Dashboard y la pertenencia a publicaciones. Dejar las tablas de aplicación fuera de Realtime salvo uso aprobado. Revisar vistas, rutinas con `SECURITY DEFINER` y otros caminos indirectos. El resultado vacío del bloque SQL anterior no permite declarar deshabilitados los servicios.

## 5. Ensayo desechable

1. Usar PostgreSQL 17 aislado, con identidad y configuración efectivas verificadas antes de cualquier escritura. Preparar dos estados autorizados. Una base vacía para comprobar la ruta completa y una base de actualización que reproduzca las nueve tablas y el historial inicial de tres migraciones. La base local ya migrada de D2 acredita la ruta local previa y no reemplaza este ensayo desde el estado base de Supabase.
2. En el estado base, incorporar datos sintéticos representativos de usuarios y volumen. Fijar el mismo commit o artefacto candidato, configuración Spatie, versión PostgreSQL y ACL del migrador y runtime. Identificar previamente cualquier diferencia administrada que el PostgreSQL local no pueda reproducir. Usar un destino Supabase de preproducción solo con permiso separado para probar el comportamiento de la plataforma.
3. Con los permisos del migrador, ensayar las etapas del procedimiento. Registrar cambios de catálogo, historia, tiempo por archivo, bloqueos, errores y capacidad de recuperación. Verificar después que los datos base se preservan y que el nuevo campo de estado sigue la decisión aprobada. Probar el fallo de una etapa y la recuperación a un destino aislado, incluyendo los archivos privados.
4. Ejecutar con el runtime candidato las pruebas de C1–C5 y las pruebas de concurrencia autorizadas. Cubrir inscripción y duplicados, roles y usuario inactivo, reserva y recepción, IVA neto/bruto, entrega y reversión, comprobante sin firma, acceso privado a evidencias y exportación. Las suites con `RefreshDatabase` solo se permiten en otra base desechable identificada y autorizada, fuera del ensayo que preserva el historial base. Repetir los chequeos de acceso para identidades permitidas y denegadas.
5. Aceptar el ensayo al comprobar 26 nombres exactos y 38 tablas esperadas, definiciones compatibles, permisos efectivos acotados, preservación de fixtures base y restauración dentro de RPO/RTO. Registrar discrepancias y solicitar aprobación para cualquier ajuste.

## 6. Actualización futura por etapas

Estas etapas son un procedimiento propuesto para una ventana posterior. Mantener detenidas las escrituras de negocio durante todo el cambio. Escoger un único ejecutor autorizado. Registrar la selección exacta de archivos por etapa y confirmar el estado después de cada una. Si se usa `php artisan migrate` con rutas explícitas, verificar primero en el ensayo que selecciona solo el grupo aprobado. Un código de salida exitoso por sí solo no acredita que se aplicó el lote. [Migraciones de Laravel](https://laravel.com/docs/13.x/migrations)

| Etapa | Alcance | Comprobación antes de avanzar |
| --- | --- | --- |
| 0 · Precontrol | Identidad, TLS, proyecto y base, esquema e historial, responsables, grants, Data API/Realtime, respaldo comprobado y ventana. Pausar escritores y procesos que modifiquen datos. | Evidencia aprobada. Confirmar que los tres registros base siguen siendo la única historia esperada y que los objetos pendientes no aparecieron. |
| 1 · Acceso y auditoría | Archivos 1–3. | Estado de usuarios verificado de forma agregada, tablas de auditoría y permisos presentes, caché controlada y sin exposición involuntaria. |
| 2 · Campañas, personas, catálogo y compras | Archivos 4–13 en orden. | FK, índices, esquema y ACL coherentes. Revisar colisiones y confirmar que el grupo figura en el historial. |
| 3 · Entrega, inventario e integridad | Archivos 14–19 en orden. | Relaciones de entrega, recepciones y reversión validadas. Confirmar CHECK y ausencia de errores o bloqueos fuera de lo ensayado. |
| 4 · Extensiones finales | Archivos 20–23 en orden. | Inventario final, reparto de IVA por modalidad, conjunto de firma opcional y ACL de los objetos nuevos verificados. |
| 5 · Verificación y decisión | Comparación del catálogo con D4.1 y controles de seguridad y preparación. | Hasta que se apruebe la apertura, mantener pausadas las escrituras. Seeder de permisos, creación de administrador y despliegue son operaciones separadas. |

No reejecutar las tres migraciones base ni usar `migrate:fresh`, `migrate:reset` o rollback automático para recuperar un fallo. Evitar un seeder de permisos implícito. `RolePermissionSeeder` puede sobrescribir asignaciones mediante sincronización y requiere autorización independiente.

## 7. Verificaciones posteriores

- **Historial y catálogo.** Verificar 26 nombres sin duplicados ni ajenos, los tres registros base intactos, 38 tablas esperadas y coincidencia de columnas, defaults, secuencias, FK, restricciones e índices. Confirmar que los índices estén válidos y que las restricciones estén validadas. Completar colaciones pendientes si afectan comparaciones.
- **Seguridad.** Repetir el inventario de propietarios, roles, grants actuales y por defecto, RLS, vistas, funciones y publicaciones. Contrastar con el Dashboard. Probar que los roles API carecen de acceso directo a los objetos de Laravel y que el runtime solo puede ejecutar lo aprobado.
- **Operación.** Revisar integridad y métricas con salidas agregadas y autorizadas. Revisar conexión, errores, bloqueos y capacidad. En preproducción, verificar autenticación, permisos, archivo privado, operaciones críticas y exportación. En producción, limitar los chequeos a la evidencia previamente aprobada y mantener datos sintéticos fuera del entorno salvo autorización específica.
- **Cierre de ventana.** Registrar versión, archivos, lote, tiempos, ejecutor, estado del observador, respaldos y evidencias. Confirmar que la credencial migradora deje de estar disponible para el runtime. Cualquier cambio de tráfico o despliegue requiere aprobación independiente.

## 8. Contingencia y autorizaciones

**Si falla una etapa**, mantener pausadas las escrituras. Registrar sentencia o migración, código de error, hora y último lote confirmado. Confirmar qué se aplicó antes de reintentar. Si la versión anterior es compatible con el esquema y estado resultantes, evaluar una reversión de aplicación sin revertir el esquema. Si hay incompatibilidad o daño, preservar el estado actual, restaurar base y evidencias emparejadas en aislamiento y conciliar las escrituras posteriores al punto de recuperación. Reapuntar tráfico o restaurar sobre el destino activo requiere aprobación expresa.

| Autorización | Alcance |
| --- | --- |
| Confirmación de seguridad | Evidencia oficial de Data API/Realtime, decisión sobre exposición, garantía del transporte y roles de runtime y migración. |
| Nueva verificación remota | Consultas de catálogo o agregadas adicionales, solo dentro de un alcance aprobado. |
| Respaldo y ensayo | Acceso autorizado al backup, volumen y claves, destino aislado, manejo de datos y eventual creación de recursos. |
| Permisos y esquema | Plan acotado de ACL, RLS, propietarios y roles, lote exacto de migraciones y ventana. |
| Operaciones separadas | Seeders, administrador inicial, cambio de tráfico, despliegue, restauración, reversión de datos o eliminación del observador. |

D4.3 termina con este documento. No se ejecutaron consultas remotas, pruebas de base de datos, migraciones, seeders, cambios de código o configuración, commits ni despliegues. El observador permanece bajo el último estado verificado, `NOLOGIN`.
