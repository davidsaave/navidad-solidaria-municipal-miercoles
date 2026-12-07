# E4 — Preparación de arquitectura y despliegue

Estado al 6 de diciembre de 2026. Preparación local en Documents, con presupuesto adicional de **$0 CLP**. La imagen queda preparada para construcción y validación. La publicación, la base remota y el almacenamiento de objetos requieren autorización posterior.

## Alcance académico vigente y E5.1

La entrega TIHI43 es una demostración académica con datos ficticios y presupuesto adicional de $0 CLP. La ruta activa es E5 Supabase Free, E6 evidencias privadas, E7 GitHub, E8 Render Free y E9 verificación de los tres perfiles, informe, 17 indicadores, ZIP y defensa. E9 incorporará la captura recuperada en E4. E10 queda fuera de la planificación. Las metas de 50 usuarios simultáneos y de resistencia de 30 minutos quedan como antecedentes históricos. Las pruebas restantes medirán la fluidez y disponibilidad con pocos usuarios durante la demostración.

**Revisión local.** Las 35 migraciones existentes aprobaron la revisión de sintaxis PHP. El archivo local de Laravel declara PostgreSQL, un host de Supabase y TLS en modo `require`. Declara sesiones y caché en base de datos. El archivo carece de clave de aplicación utilizable y de las dos claves HMAC. Su destino queda excluido de E5 hasta confirmar el proyecto dedicado. La inspección fue estática y `backend/.env` sigue ignorado por Git. El seeder base carga los roles y permisos de Spatie. El fixture de D5 verifica un clúster local concreto y sirve como referencia de datos sintéticos. El alta inicial se hará mediante el comando existente con expediente firmado de la instalación académica.

1. Identificar un proyecto Free nuevo o dedicado con nombre y referencia exacta. Tras autorización, confirmar plan, identidad y ausencia de datos ajenos antes de escribir. Deshabilitar Data API si el proyecto dedicado permite hacerlo y Laravel es su único consumidor. En caso contrario, revisar esquemas expuestos, privilegios de `anon` y `authenticated` y RLS antes de crear tablas académicas. [Seguridad de datos en Supabase](https://supabase.com/docs/guides/database/secure-data)
2. Usar configuración aislada del proceso y credenciales propias de la demo. Elegir conexión directa con IPv6 o pooler de sesión con IPv4. Validar `verify-full` con el CA del proyecto, mantener `APP_KEY` y las claves HMAC distintas y estables y separar el rol de migración del rol de Laravel con permisos de operación acotados. [Conexión a PostgreSQL](https://supabase.com/docs/guides/database/connecting-to-postgres) · [Plan Free](https://supabase.com/pricing)
3. Con autorización de escritura, ejecutar las migraciones existentes y `RolePermissionSeeder` sobre el proyecto académico verificado. Aprovisionar las tres cuentas ficticias por los flujos autorizados. Cargar una campaña corta con inscripción, validación, juguete y stock. Verificar acceso por perfil, permisos y la conexión TLS. Conservar el diario del alta firmada en el entorno que la ejecuta. E6 resolverá la persistencia privada de evidencias.

Las referencias a producción institucional en las secciones históricas de E4 quedan fuera del alcance vigente. El expediente académico conserva los hallazgos previos de rendimiento.

## Arquitectura propuesta

Un Web Service Docker en Render recibe HTTPS desde los navegadores. Apache escucha en `0.0.0.0:$PORT` y sirve el build de React y los recursos estáticos desde `/app/public`. Las rutas de la SPA vuelven a `index.html` y las de Laravel pasan al front controller. React usa una URL relativa para la API. Laravel conserva Sanctum y consulta PostgreSQL por Eloquent. Los equipos y teléfonos usan un navegador compatible. [Web Services de Render](https://render.com/docs/web-services)

~~~mermaid
flowchart LR
    N[Navegadores de computadores y teléfonos] -->|HTTPS y mismo origen| R[Render Web Service]
    R --> A[Apache con PHP 8.4]
    A --> F[React y recursos estáticos]
    A --> L[Laravel y Sanctum]
    L -->|PDO y TLS| D[(PostgreSQL Supabase)]
    L -.->|Integración futura por Laravel| B[Bucket privado]
~~~

GitHub sería el origen del código para un único servicio. Las evidencias se descargarían desde rutas Laravel con los permisos vigentes. El diseño prescinde de una SPA externa, workers permanentes y una instancia Redis adicional. El estado relacional y los archivos duraderos tienen destinos independientes.

## Requisitos y archivos

| Componente | Requisito y decisión |
| --- | --- |
| PHP y Composer | Laravel 13.44.1 exige PHP ^8.3. Imagen PHP 8.4, Composer 2 y `composer.lock` sin cambios. Sanctum 4.4.0 y Spatie Permission 8.0.0. |
| Extensiones | Plataforma Composer con Ctype, DOM, Fileinfo, Filter, Hash, Iconv, JSON, Libxml, Mbstring, OpenSSL, PCRE, Session y Tokenizer. La aplicación usa PDO PostgreSQL, GD con JPEG, PNG y WebP, Sodium, XMLWriter, zlib, ZipArchive y OPcache en el servidor. La imagen agrega bcmath y comprueba extensiones durante la construcción. |
| PostgreSQL | Regresión local en PostgreSQL 17. La CLI instalada reportó 17.12. E5 deberá comprobar la versión efectiva del proyecto, las funciones del esquema y los planes con datos sintéticos. |
| Frontend | Node 24 para la imagen, npm provisto por la imagen y `npm ci` desde el lock. Vite 8.3.8 requiere Node 20.19+ en la rama 20 o 22.12+. El lock incluye herramientas con requisitos más estrictos dentro de la rama 22 y Node 24 los satisface. React 19.3.1, TypeScript 7.0.2, Bootstrap 5.3.9 y Axios 1.21.1. |
| PDF y Excel | La constancia se imprime o guarda como PDF mediante el navegador. Las exportaciones se generan en PHP con XMLWriter, zlib y ZipArchive. |
| Firma y QR | Firma capturada en el navegador y validada con GD en Laravel. `qrcode` 1.5.4 y `qr-scanner` 1.4.2 se empaquetan en el frontend, incluido el worker. Cámara con HTTPS, permiso del usuario y prueba física pendiente. |

| Archivo | Propósito |
| --- | --- |
| `Dockerfile` | Compilación multietapa. Separa Node, Composer, dependencias PHP de producción y bibliotecas de compilación. Ejecuta Apache como `www-data` y prepara los directorios escribibles de Laravel. |
| `.dockerignore` | Lista permitida para el contexto de compilación. Excluye entornos, dependencias instaladas, archivos privados, documentación de revisión, respaldos y clústeres. |
| `deploy/apache-site.conf`, `deploy/apache-runtime.conf`, `deploy/ports.conf` | Sirven la SPA y las rutas Laravel, limitan procesos y tamaño de petición, y escuchan el puerto de Render. |
| `deploy/php-production.ini`, `deploy/health.php` | Límites de PHP y sonda local HTTP de `/up`. |
| `deploy/produccion.env.example` | Referencia para el entorno futuro, con campos de secretos vacíos y host ficticio. |
| `docs/preparacion-despliegue-e4.md` | Diseño, validaciones y guías de construcción, publicación y reversión. |
| [Captura E4](evaluacion-final/evidencias/e4/encargado-resolucion-consultada.png) | El Encargado sintético ve su solicitud aceptada. Los dos guiones y sus registros quedaron en el laboratorio existente. |

## Configuración futura y controles de seguridad

| Grupo | Configuración |
| --- | --- |
| Identidad y claves | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` y `FRONTEND_URL` con el mismo origen HTTPS. Inyectar `APP_KEY` y las dos claves HMAC por el gestor de secretos. Mantener separadas y estables las claves de cifrado y búsqueda durante despliegues y reversiones. |
| Proxy y transporte | Terminar TLS en Render. Apache interpreta `X-Forwarded-Proto: https` desde el ingreso. Antes de habilitar tráfico, verificar que Render controle ese encabezado y que el origen directo quede inaccesible. Esta preparación conserva el comportamiento de IP de Laravel y evita confiar globalmente en `X-Forwarded-For`. Validar IP real, host efectivo y límites de tasa en E5, dado que varios clientes podrían compartir la IP del proxy. |
| Sanctum, sesión y CSRF | `SANCTUM_STATEFUL_DOMAINS` contiene el host público sin esquema y, si aplica, su puerto. `CORS_ALLOWED_ORIGINS` usa el origen HTTPS exacto. Cookie de sesión Secure, HttpOnly, SameSite Lax, path `/` y host propio al omitir `SESSION_DOMAIN`. Axios conserva credenciales y token XSRF. Mantener un Referrer-Policy que preserve el origen para que Sanctum reconozca la SPA. Comprobar cookies, CSRF, login/logout y respuestas 401/403 en el host final. |
| PostgreSQL | Usar `DB_CONNECTION=pgsql`, host, puerto, base, usuario y contraseña del entorno aprobado. Preferir conexión directa si existe conectividad IPv6 o Shared Pooler en modo sesión si se necesita IPv4. Validar TLS con `DB_SSLMODE=verify-full` y el CA oficial por `PGSSLROOTCERT`. Dejar `DB_URL` ausente al usar campos separados. Revisar roles y grants de mínimo privilegio, RLS según acceso y Data API antes de habilitar el proyecto. [Conexión PostgreSQL de Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres) |
| Estado operativo | `SESSION_DRIVER=database`, `SESSION_ENCRYPT=true`, `CACHE_STORE=database` y `QUEUE_CONNECTION=sync`. Confirmar el esquema de sesiones, caché y recuperación de contraseña por un procedimiento autorizado. El ejemplo usa `MAIL_MAILER=array`, por lo que la entrega real de correos queda pendiente de un canal autorizado. |
| Registros | Laravel emite a stderr y Apache registra método, estado, tamaño y duración sin URL, query, cookies ni cuerpo. Antes de exponer el servicio, verificar redacción de PII en excepciones, retención y acceso a logs. Las operaciones de negocio conservan la auditoría Laravel. |
| Límites | Se mantienen los límites Laravel de login, recuperación, inscripciones, entregas y exportaciones. Apache permite hasta 12 MiB por petición y PHP hasta dos archivos de 5 MiB para firma y foto. Punto inicial de dos procesos PHP, 128 MiB por solicitud, 65 s de ejecución PHP y timeout Apache de 90 s. Son valores de preparación sujetos a medición con CPU limitada. |
| Salud | Render puede usar GET `/up`. Docker comprueba HTTP 200 en loopback. Reporta disponibilidad de aplicación sin exponer destinos, claves ni estado interno de PostgreSQL. Validar autorización y persistencia con pruebas separadas. [Health Checks de Render](https://render.com/docs/health-checks) |

## Persistencia y acceso a evidencias

| Uso del disco observado | Estrategia |
| --- | --- |
| Firmas en `delivery-signatures`, fotos de entrega en `delivery-evidence` y fotos de catálogo en `toy-photos` | Son duraderas y actualmente usan disco privado local explícito. Cambiar solo `FILESYSTEM_DISK` no mueve estas operaciones. Antes de un piloto público que escriba evidencias, parametrizar e integrar un adaptador privado en los servicios de lectura, escritura, reemplazo y compensación. |
| Comprobantes y constancias | El comprobante y sus referencias se conservan en PostgreSQL. Las vistas obtienen firmas/fotos a través de Laravel. La impresión a PDF se produce en el navegador. Un PDF que deba archivarse se trataría como objeto privado. |
| XLSX, CSV e imágenes de entrada | Los XLSX de varios libros escriben archivos de hoja y ZIP temporales en áreas privadas, con bloqueo local de exportación y limpieza. Las exportaciones más pequeñas usan `php://temp` y buffers. Las cargas multipart usan temporales PHP. Validar cuota transitoria, cierre y limpieza incluso tras fallos o cancelación. Un bloqueo del disco solo coordina procesos que comparten ese disco. |
| Vistas compiladas, manifiestos, sesiones locales y caché de archivos | Los manifiestos y vistas son regenerables y requieren permisos de escritura en `bootstrap/cache` y `storage/framework`. En el entorno futuro, sesiones y caché usan PostgreSQL. |
| Confianza y diario institucional | La configuración de confianza se suministra como archivo protegido. El diario y su checkpoint requieren escrituras duraderas y reconciliación con PostgreSQL. El disco efímero no satisface este requisito. Definir y validar almacenamiento y operación institucional antes de habilitar comandos o flujos que lo requieren. |

La propuesta es un bucket privado de Supabase Storage, con referencias opacas por objeto y credenciales exclusivamente de servidor. Laravel comprueba autorización por recurso y rol antes de servir una descarga privada. Priorizar el streaming autenticado y reservar enlaces firmados de vida corta para casos que requieran descarga directa. Incorporar verificación de tipo y tamaño, inventario y restauración, retención, detección de huérfanos, y compensación cuando falle la escritura del objeto o la transacción. Las cuentas y datos de demostración serán sintéticos. [Buckets privados de Supabase](https://supabase.com/docs/guides/storage/buckets/fundamentals)

## Capacidad y presupuesto

| Servicio | Límites publicados consultados | Implicación |
| --- | --- | --- |
| Render Free y Hobby | 0,1 CPU, 512 MB RAM, 750 h mensuales por workspace, suspensión tras 15 min sin tráfico entrante y reactivación de alrededor de un minuto. Sistema de archivos efímero, 5 GB de transferencia saliente en Hobby y 500 min mensuales de compilación. Render puede suspender servicios Free por tráfico saliente anormal, incluso hacia una base externa. | Una demostración breve con datos sintéticos puede evaluarse bajo cuotas. Sin medio de pago, agotar transferencia suspende y agotar minutos impide compilar. Mantener el presupuesto en cero y verificar consumos reales antes y durante cualquier demostración. |
| Supabase Free/Nano | CPU compartida, 500 MB RAM, 500 MB de base, 1 GB de archivos, 5 GB de transferencia y 5 GB de transferencia cacheada. Pausa tras una semana de inactividad. 60 conexiones directas y 200 clientes pooler, con pool predeterminado de 15. | Mantener acotados los procesos, la concurrencia y el tráfico interregional. Los permisos no convierten los objetos privados en descargas cacheadas. Medir almacenamiento y transferencia por separado antes de habilitar fotos. |

Fuentes oficiales consultadas el 6 de diciembre de 2026. [Render Free](https://render.com/docs/free) · [Planes de cómputo](https://render.com/docs/compute-plans) · [Transferencia](https://render.com/docs/outbound-bandwidth) · [Compilación](https://render.com/docs/build-pipeline) · [Supabase Free](https://supabase.com/pricing) · [Conexiones de Supabase](https://supabase.com/docs/guides/platform/compute-and-disk)

E3.8.3 registró 156 pruebas y 2.197 aserciones con estadísticas actualizadas, y una rendición local de 15 hojas para 13.500 inscripciones en 2.259,8 ms. Con estadísticas frías, la consulta alcanzó 45 s y falló. El umbral local de memoria disponible de 2 GiB queda por encima de la capacidad de la instancia Free y era un resguardo del entorno de prueba, no una medición del consumo de la aplicación. Medir RSS y disco transitorio de exportaciones, saturación de procesos, latencia de red, conexiones, tiempo hasta disponibilidad en frío y latencias bajo concurrencia. Incluir consultas concurrentes mientras se genera una rendición. La carga institucional exige sus propias metas de disponibilidad, retención y recuperación, capacidad medida y una solución duradera para las evidencias y el diario. [Cierre E3.8.3](evaluacion-final/Revision_E3.8.3/revision/cierre-tecnico-e383.md)

## Construcción y publicación futuras

1. Con un Docker disponible y autorizado, ejecutar desde la raíz `docker build --tag navidad-solidaria:e4 .`. La construcción descarga imágenes y dependencias de registros públicos. Los lockfiles fijan las dependencias de la aplicación. Para fijar también la base, pasar referencias por digest mediante `NODE_IMAGE`, `COMPOSER_IMAGE` y `PHP_IMAGE`, y conservar la resolución de paquetes Debian o fijar un snapshot verificado antes de producir el artefacto de referencia.
2. Probar arranque y `/up` en una red local aislada. Para flujos autenticados, usar un clúster desechable identificado y verificado bajo el marco de autorización vigente. Verificar imagen sin secretos, usuario efectivo, SPA en ruta profunda, assets y rutas inexistentes, cookies y CSRF, acceso privado, PDF, XLSX, firma/fotos de 5 MiB, cámara y dos solicitudes concurrentes. Repetir el arranque y verificar persistencia. Revisar los límites reales al reproducir 0,1 CPU y 512 MB.
3. En E5, con autorización para GitHub, preparar la primera revisión del índice y publicar un repositorio privado con acceso explícito. Usar una lista permitida de código y despliegue. Excluir laboratorios, evidencias de pruebas, documentos académicos, archivos `.env`, credenciales, perfiles y exportaciones. Confirmar condiciones Free, consumo del workspace y ausencia de tarjeta.
4. Tras autorización para cada servicio, configurar un Web Service Docker Free en Render, con despliegue automático desactivado inicialmente, `/up`, valores de runtime y CA fuera de la imagen. Preparar por separado el PostgreSQL y, si procede, el bucket de demostración sintética. Verificar TLS, acceso mínimo, permisos de datos y recuperación. Aprobar explícitamente carga del esquema, seed e integración de evidencias antes de operar. El arranque de Apache carece de pasos de migración o seed.
5. Antes de habilitar una demostración, ensayar HTTPS/Sanctum desde computador y teléfono, revisar la política de proxy, medir volumen y cuotas, y ensayar recuperación. Si el correo real, el diario o las evidencias duraderas siguen pendientes, excluir esas operaciones del escenario público y mantener los flujos de verificación exclusivamente locales.

## Reversión

Registrar revisión, digest, lockfiles y configuración que funcionaron. Ante un problema, detener operaciones de escritura y volver a la imagen validada anterior si el esquema y los objetos siguen siendo compatibles. Conservar las mismas claves, los objetos existentes y el historial de auditoría. Verificar `/up`, autenticación y recuperación de evidencia después de revertir. Si hubo cambio de esquema, datos u objetos, seguir un plan de restauración autorizado y ensayado en una copia. Render limita el rollback Free a dos despliegues previos. [Render Free](https://render.com/docs/free)

## Verificaciones ejecutadas y pendientes de E5

- Las verificaciones estáticas aprobaron la lista permitida de compilación, los archivos referenciados, usuario no privilegiado, destino de las rutas, arranque, TLS, cookies y campos de secretos vacíos. Las 306 rutas del ZIP de código de E3.8.3 y el Word y PDF académicos coinciden byte a byte con los archivos de Documents.

- PHP CLI 8.4.27 confirmó PDO PostgreSQL, GD, Zip, XMLWriter, zlib, Sodium, OpenSSL y Fileinfo. `php -l deploy/health.php` aprobó. La sonda devolvió 1 al apuntar a un puerto sin servidor. `composer validate` y `composer check-platform-reqs --lock --no-dev` terminaron con código 0. Composer señaló como advertencia la versión exacta 13.44.1, fijada intencionalmente.
- Oxlint y el build TypeScript/Vite aprobaron con Node 26.13.1 y npm 11.20.0 instalados. El bundle con `VITE_API_BASE_URL=/` conserva origen único, credenciales y token CSRF. Se comprobó la resolución de `/api/me` y `/sanctum/csrf-cookie` en Axios. Vite avisó de un fragmento principal de 505,40 kB minificado, 145,77 kB gzip.
- `composer audit --locked` y `npm audit` finalizaron con código 0 y sin avisos reportados mediante los registros públicos. Los lockfiles se conservaron y las auditorías prescindieron de instalaciones.
- La captura del Encargado quedó completada en Chrome mediante cuentas sintéticas. Un primer guion no confirmó la decisión administrativa a tiempo. En el segundo recorrido el Administrador resolvió por la API normal con HTTP 200 y el Encargado consultó su propia solicitud con estado «Aceptada» por API y pantalla. Se verificó la identidad del clúster desechable antes de usarlo y se detuvo al final. El Word y PDF E3.8.3 permanecen como evidencia histórica.
- Docker carece de ejecutable en este entorno. Quedan pendientes construir la imagen, comprobar Apache y OPcache Linux, ejecutar la sonda positiva y probar comportamiento y consumo en contenedor. WSL y Docker Desktop requieren autorización si deben instalarse o activarse.
- Siguen pendientes la latencia con estadísticas frías, resistencia de 30 minutos, cámara y dispositivos físicos, datos de portada, publicación GitHub, demostración presencial y defensa. E5 requiere autorización para validar el contenedor si falta la herramienta, publicar el repositorio, configurar Render/Supabase, conectar PostgreSQL remoto, aplicar el esquema o datos, crear almacenamiento privado y validar el escenario permitido. Cualquier operación con costo exige autorización expresa acorde al presupuesto vigente.
