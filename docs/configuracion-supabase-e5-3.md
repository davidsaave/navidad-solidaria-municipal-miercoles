# E5.3 — Supabase para la demostración TIHI43

Proyecto **navidad solidaria**, referencia `tsomaylcaqawyoyvpnuh`, región `us-east-1`, plan **Free**. Operación académica del 6 de diciembre de 2026, con datos ficticios y costo adicional **$0 CLP**.

## Comprobaciones y respaldo

Al inicio había nueve tablas en `public`, tres migraciones de Laravel y ocho tablas vacías. Los conteos de usuarios, datos de negocio, buckets y objetos de evidencia eran cero. El estado observado coincidía con E5.2. Se guardó un respaldo lógico del esquema `public` antes de las escrituras y se comprobó que contenía las nueve tablas y sus entradas de datos. SHA-256 del respaldo `CBA2A11971B68FE3A8745B02A7D196494847830DEEBE1E16ED820715634F90EF`.

La conexión al pooler de sesión en el puerto 5432 pasó con `verify-full`, con validación de cadena y nombre del servidor. Se negoció TLS 1.3 en el tramo cliente–pooler. El CA descargado corresponde a Supabase Root 2021 CA. SHA-256 del archivo CA `700723581420DD1AC98FD7E9AC529F0EF210EADCAF87FC868A3AD7D114C2F3B7`. Laravel confirmó el mismo destino con configuración aislada. [Conexión psql y certificado](https://supabase.com/docs/guides/database/psql) · [Modos de TLS](https://supabase.com/docs/guides/platform/ssl-enforcement)

## Migraciones y acceso

La vista previa identificó las 32 migraciones pendientes. Se revisó la operación de borrado de la vista previa y correspondía al cuerpo de un disparador sobre una tabla nueva, sin borrado de registros iniciales al migrar. Laravel ejecutó `migrate --force` con código 0. El historial remoto coincide por nombre con los **35 archivos locales**. El inventario actual contiene **48 tablas, 88 claves foráneas, 63 CHECK y 187 índices** en `public`. PostgreSQL reportó cero índices inválidos y cero restricciones pendientes de validar.

El rol `nsm_academica_runtime` conecta con credenciales propias y no tiene privilegio CREATE sobre el esquema. Tiene permisos operativos sobre 45 tablas y secuencias necesarias. El historial de migraciones y las dos tablas del alta institucional quedan fuera de su acceso. El rol de aplicación puede insertar y consultar el registro de auditoría. RLS está activa en las 48 tablas, con políticas para el rol dedicado en las 45 operativas. Los roles `anon` y `authenticated` carecen de acceso efectivo a esas tablas. `authenticator` y `service_role` tampoco tienen permisos efectivos SELECT en ellas. Los cambios de permisos y RLS se limitaron a `public`.

Quedó pendiente confirmar y desactivar el interruptor global de Data API. El conector disponible no permite gestionar ese ajuste. La protección efectiva de las tablas se comprobó por permisos y RLS. El acceso de React sigue pasando por Laravel, Sanctum y Spatie. [Seguridad de la Data API](https://supabase.com/docs/guides/api/securing-your-api)

## Datos y pruebas

`RolePermissionSeeder` terminó con código 0. El Administrador ficticio se aprovisionó con expediente Ed25519 y diario independiente. El Encargado y el Entregador se crearon, aprobaron y activaron mediante el servicio de administración de cuentas. Las credenciales y claves se entregan en archivos CLIXML protegidos con DPAPI en la carpeta privada local, utilizables por el mismo usuario de Windows. El respaldo, ambos expedientes generados, el diario válido y los registros de operación quedan en esa carpeta, excluida de Git.

Se verificaron **3 cuentas y 3 aprobaciones, 1 campaña, 1 territorio, 1 organización, 1 punto con 1 horario, 3 beneficiarios, 3 adultos responsables, 3 inscripciones, 2 validaciones y 1 asignación activa**. Se ingresaron 8 unidades del juguete ficticio, se distribuyeron 5 al punto y se reservó 1. El conteo de buckets y evidencias remotas sigue en cero. La base ocupaba aproximadamente **14,84 MiB** de espacio físico al medirla. El consumo facturable detallado no estaba disponible en el conector. [Límite publicado de Supabase Free](https://supabase.com/pricing)

**Chrome:** el recorrido final terminó con código 0 y dejó tres capturas en el laboratorio protegido. Cada perfil inició sesión, confirmó su rol en `/api/me` y cerró sesión, tras lo cual esa ruta devolvió HTTP 401. El Administrador consultó planificación, inventario y validaciones. El Encargado consultó opciones e inscripción propia y recibió HTTP 403 en inventario. El Entregador consultó la reserva pendiente desde un viewport móvil y recibió HTTP 403 en las rutas de planificación y del portal. Los servicios Laravel confirmaron la creación de beneficiarios, registro, validación, distribución y reserva y Chrome comprobó el estado persistido. La prueba usó Laravel y Chrome locales, sesiones en PostgreSQL y el rol dedicado sobre Supabase. Las dos primeras esperas de inicio de sesión agotaron los 10 segundos. El recorrido final usó una espera máxima de 60 segundos por comprobación, sin tomar ese límite como métrica de rendimiento. Los servidores locales de prueba quedaron detenidos.

## Parámetros para Render y siguiente autorización

Mantener `APP_ENV=production`, `APP_DEBUG=false`, origen HTTPS único, cookies seguras, sesiones y caché en base de datos. Usar el pooler de sesión del proyecto con puerto 5432, base `postgres`, usuario `nsm_academica_runtime.tsomaylcaqawyoyvpnuh` y su contraseña privada. Configurar `DB_SSLMODE=verify-full` y `PGSSLROOTCERT` con el CA de Supabase en la ruta protegida del entorno. Inyectar las mismas claves de aplicación y HMAC usadas para los datos académicos. El usuario de migración queda reservado para mantenimiento autorizado. Mantener en localhost la configuración de Chrome de esta etapa. Confirmar y desactivar Data API desde un acceso autorizado al panel de Supabase antes de publicar.

E6 requiere autorización separada para crear el bucket privado del proyecto, configurar sus accesos, integrar las rutas existentes de firmas y fotos con almacenamiento duradero y comprobar lectura, escritura y denegaciones con datos ficticios. Las pruebas de entrega con firma o foto dependen de ese trabajo. El expediente de alta y su diario se conservan en el entorno local protegido.

`backend/.env` se conservó. Las pruebas se limitaron a operaciones de tamaño académico. E6 queda a la espera de autorización.
